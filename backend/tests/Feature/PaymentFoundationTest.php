<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\OrganizationRole;
use App\Exceptions\ConflictException;
use App\Filament\Resources\PaymentResource;
use App\Models\Assignment;
use App\Models\Category;
use App\Models\CommissionRule;
use App\Models\LedgerEntry;
use App\Models\LedgerPosting;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\SellerTransfer;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\AssignmentService;
use App\Services\CheckoutService;
use App\Services\CommissionRuleService;
use App\Services\DisputeService;
use App\Services\LedgerService;
use App\Services\PaymentStateService;
use App\Services\PayoutService;
use App\Services\RefundService;
use App\Services\SellerAccountService;
use App\Services\TransferService;
use App\Support\Payments\FakePaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaymentFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_freelancer_and_team_seller_accounts_store_only_foundation_fields(): void
    {
        $freelancer = User::factory()->create();
        $manager = User::factory()->create(['account_type' => AccountType::IndependentTeam]);
        $organization = Organization::query()->create([
            'name' => 'Payee Team',
            'slug' => 'payee-team-seller',
            'type' => 'independent_team',
        ]);
        OrganizationMember::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $manager->id,
            'role' => OrganizationRole::Owner,
            'is_primary' => true,
        ]);

        $freelancerAccount = app(SellerAccountService::class)->startFreelancer($freelancer);
        $teamAccount = app(SellerAccountService::class)->startTeam($manager, $organization);

        $this->assertSame('freelancer', $freelancerAccount->seller_type->value);
        $this->assertSame('team', $teamAccount->seller_type->value);
        $this->assertSame('SIMULATED', $freelancerAccount->label);
        $this->assertNull($freelancerAccount->provider_account_reference);
        $this->assertDatabaseMissing('seller_accounts', ['provider_account_reference' => 'bank']);
        $this->assertFalse(in_array('pan', array_keys($freelancerAccount->getAttributes()), true));
    }

    public function test_checkout_rejects_usd_mismatch_and_missing_configuration(): void
    {
        [$studio, $assignment] = $this->payableAssignment();
        $usd = $this->historicalUsdAssignment($studio);

        $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/assignments/'.$usd->id.'/checkout', ['idempotency_key' => 'usd-1'])
            ->assertStatus(409);

        DB::table('assignments')->where('id', $assignment->id)->update(['agreed_budget' => 100]);

        $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/assignments/'.$assignment->id.'/checkout', ['idempotency_key' => 'mismatch-1'])
            ->assertStatus(409)
            ->assertJsonFragment(['message' => 'The assignment snapshot does not match the accepted proposal.']);
    }

    public function test_checkout_uses_the_assignment_amount_and_blocks_a_duplicate(): void
    {
        [$studio, $assignment] = $this->readyAssignment();
        $assignment->project->update(['budget_max' => 1]);

        $first = $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/assignments/'.$assignment->id.'/checkout', ['idempotency_key' => 'checkout-1'])
            ->assertCreated()
            ->assertJsonPath('data.amount_paise', 640000)
            ->assertJsonPath('data.label', 'SIMULATED');

        $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/assignments/'.$assignment->id.'/checkout', ['idempotency_key' => 'checkout-2'])
            ->assertStatus(409);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('payment_intents', 1);
        $this->assertSame($first->json('data.reference'), $first->json('data.reference'));
    }

    public function test_fake_success_and_failure_do_not_trust_the_browser(): void
    {
        [$studio, $assignment, $provider] = $this->readyAssignment();
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'success-1');
        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');

        $this->actingAs($provider, 'sanctum')
            ->patchJson('/api/v1/payments/1/capture')
            ->assertNotFound();

        $confirmed = app(PaymentStateService::class)->confirm($intent->fresh(), $studio);
        $payment = $confirmed->payment;

        $this->assertSame('captured', $payment->status->value);
        $this->assertSame('closed', $confirmed->status->value);
        $this->assertSame('SIMULATED', $payment->label);
        $this->assertSame('held', $payment->transfer->status->value);

        $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/payments/'.$payment->id.'/capture')
            ->assertForbidden();

        [$studioTwo, $assignmentTwo] = $this->readyAssignment('failed-shot');
        $failedIntent = app(CheckoutService::class)->start($assignmentTwo, $studioTwo, 'fail-1');
        app(FakePaymentGateway::class)->simulatePayment($failedIntent->provider_order_reference, 'failed');
        $failed = app(PaymentStateService::class)->confirm($failedIntent->fresh(), $studioTwo);

        $this->assertSame('failed', $failed->status->value);
        $this->assertNull($failed->payment);
    }

    public function test_timeout_must_be_fetched_before_retry(): void
    {
        [$studio, $assignment] = $this->readyAssignment();
        $finance = $this->financeAdmin();
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'timeout-1');
        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');
        $payment = app(PaymentStateService::class)->confirm($intent->fresh(), $studio)->payment;
        $transfer = $payment->transfer;
        $attempt = $transfer->attempts()->first();
        $attempt->update(['status' => 'unknown', 'failure_reason' => 'timeout', 'resolved_at' => null]);
        $transfer->update(['status' => 'failed', 'failure_reason' => 'timeout']);
        DB::table('fake_gateway_records')->where('reference', $attempt->provider_transfer_reference)->update(['status' => 'unknown']);

        try {
            app(TransferService::class)->retry($transfer->fresh(), $finance);
            $this->fail('An unresolved timeout must not create a second transfer.');
        } catch (ConflictException $exception) {
            $this->assertStringContainsString('unresolved', $exception->getMessage());
        }

        app(FakePaymentGateway::class)->confirmUnknownTransfer($attempt->provider_transfer_reference);
        $retried = app(TransferService::class)->retry($transfer->fresh(), $finance);

        $this->assertSame('held', $retried->status->value);
        $this->assertSame(1, $retried->attempts()->count());
    }

    public function test_duplicate_and_delayed_webhooks_are_idempotent(): void
    {
        [$studio, $assignment] = $this->readyAssignment();
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'hook-1');
        $body = json_encode(['order_reference' => $intent->provider_order_reference, 'delay_seconds' => 120], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $body, 'test-simulated-webhook-secret');

        $this->call('POST', '/api/v1/webhooks/payments/fake', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYMENT_SIGNATURE' => $signature,
            'HTTP_X_PAYMENT_EVENT_ID' => 'evt-delayed',
            'HTTP_X_PAYMENT_EVENT_TYPE' => 'payment.captured',
        ], $body)->assertOk()->assertJsonPath('data.status', 'received');

        $this->assertDatabaseCount('payments', 0);

        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');
        $event = WebhookEvent::query()->first();
        $event->update(['available_at' => now()->subSecond()]);
        app(\App\Services\WebhookService::class)->process($event->fresh());

        $this->call('POST', '/api/v1/webhooks/payments/fake', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYMENT_SIGNATURE' => $signature,
            'HTTP_X_PAYMENT_EVENT_ID' => 'evt-delayed',
            'HTTP_X_PAYMENT_EVENT_TYPE' => 'payment.captured',
        ], $body)->assertOk();

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseCount('payments', 1);

        $this->call('POST', '/api/v1/webhooks/payments/fake', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYMENT_SIGNATURE' => 'bad',
            'HTTP_X_PAYMENT_EVENT_ID' => 'evt-bad',
        ], $body)->assertStatus(400);
    }

    public function test_ledger_postings_balance_and_cannot_be_edited(): void
    {
        [$studio, $assignment] = $this->readyAssignment();
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'ledger-1');
        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');
        $payment = app(PaymentStateService::class)->confirm($intent->fresh(), $studio)->payment;
        $posting = LedgerPosting::query()->where('payment_id', $payment->id)->where('event_type', 'capture')->first();
        $debit = (int) $posting->entries()->where('side', 'debit')->sum('amount_paise');
        $credit = (int) $posting->entries()->where('side', 'credit')->sum('amount_paise');

        $this->assertSame($debit, $credit);
        $this->assertSame(640000, $debit);

        try {
            $posting->update(['reason' => 'changed']);
            $this->fail('A posted ledger record must stay immutable.');
        } catch (ConflictException $exception) {
            $this->assertStringContainsString('cannot be changed', $exception->getMessage());
        }

        try {
            LedgerEntry::query()->first()->delete();
            $this->fail('A posted ledger line must stay immutable.');
        } catch (ConflictException $exception) {
            $this->assertStringContainsString('cannot be deleted', $exception->getMessage());
        }

        $reversal = app(LedgerService::class)->reverse($posting->load('entries'), 'SIMULATED correction');
        $this->assertSame($posting->id, $reversal->reverses_posting_id);
    }

    public function test_refund_and_dispute_simulations_update_payment_status(): void
    {
        [$studio, $assignment] = $this->readyAssignment();
        $finance = $this->financeAdmin();
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'refund-1');
        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');
        $payment = app(PaymentStateService::class)->confirm($intent->fresh(), $studio)->payment;

        app(RefundService::class)->simulate($payment, $studio, 20000, 'refund-partial');
        $this->assertSame('partially_refunded', $payment->fresh()->status->value);

        $dispute = app(DisputeService::class)->open($payment->fresh(), $studio);
        $this->assertSame('disputed', $payment->fresh()->status->value);
        app(DisputeService::class)->resolve($dispute, $finance, 'won');
        $this->assertSame('partially_refunded', $payment->fresh()->status->value);
    }

    public function test_unauthorized_users_and_admins_cannot_move_money(): void
    {
        [$studio, $assignment, $provider] = $this->readyAssignment();
        $admin = User::factory()->admin()->create();
        $finance = $this->financeAdmin();
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'auth-1');
        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');
        $payment = app(PaymentStateService::class)->confirm($intent->fresh(), $studio)->payment;

        $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/assignments/'.$assignment->id.'/checkout', ['idempotency_key' => 'seller-checkout'])
            ->assertStatus(409);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/payments/'.$payment->id)
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/finance/commission-rules', ['version' => 9, 'rate_bps' => 1000])
            ->assertStatus(409);

        $this->actingAs($finance, 'sanctum')
            ->getJson('/api/v1/payments/'.$payment->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'captured');

        $this->actingAs($studio, 'sanctum')
            ->getJson('/api/v1/payments/'.$payment->id)
            ->assertOk();

        $this->actingAs($admin);
        $this->assertFalse(PaymentResource::canViewAny());
        $this->assertFalse(PaymentResource::canCreate());
        $this->actingAs($finance);
        $this->assertTrue(PaymentResource::canViewAny());
        $this->assertFalse(PaymentResource::canEdit($payment));
    }

    public function test_multiple_released_transfers_can_share_one_payout(): void
    {
        config(['payments.release_rule' => 'simulated-test-rule']);
        $finance = $this->financeAdmin();
        [$studio, $first] = $this->readyAssignment('payout-one');
        $provider = $first->assignee;
        $second = $this->secondAssignment($studio, $provider, 'payout-two');

        $transfers = [];
        foreach ([$first, $second] as $index => $assignment) {
            $intent = app(CheckoutService::class)->start($assignment, $studio, 'payout-'.$index);
            app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');
            $payment = app(PaymentStateService::class)->confirm($intent->fresh(), $studio)->payment;
            $transfers[] = app(TransferService::class)->release($payment->transfer, $finance);
        }

        $payout = app(PayoutService::class)->settle($finance, [$transfers[0]->id, $transfers[1]->id]);

        $this->assertSame('settled', $payout->status->value);
        $this->assertSame(2, $payout->items()->count());
        $this->assertSame('SIMULATED', $payout->label);
        $this->assertSame(2, SellerTransfer::query()->whereIn('id', [$transfers[0]->id, $transfers[1]->id])->count());
    }

    public function test_checkout_stays_blocked_without_a_configured_commission_rate(): void
    {
        [$studio, $assignment, $provider] = $this->payableAssignment();
        $finance = $this->financeAdmin();
        $seller = app(SellerAccountService::class)->startFreelancer($provider);
        app(SellerAccountService::class)->applySimulatedVerification($seller, $finance, 'active');
        app(CommissionRuleService::class)->activate($finance, 1, null);

        $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/assignments/'.$assignment->id.'/checkout', ['idempotency_key' => 'no-rate'])
            ->assertStatus(409)
            ->assertJsonFragment(['message' => 'No active commission rule with a configured rate is available.']);

        $this->assertSame(0, CommissionRule::query()->whereNotNull('rate_bps')->count());
    }

    /**
     * @return array{0: User, 1: Assignment, 2: User}
     */
    private function readyAssignment(string $slug = 'payment-shot'): array
    {
        [$studio, $assignment, $provider] = $this->payableAssignment($slug);
        $finance = $this->financeAdmin();
        $seller = app(SellerAccountService::class)->startFreelancer($provider);
        app(SellerAccountService::class)->applySimulatedVerification($seller, $finance, 'active');

        if (! CommissionRule::query()->where('active', true)->whereNotNull('rate_bps')->exists()) {
            app(CommissionRuleService::class)->activate($finance, 1, 1000);
        }

        return [$studio, $assignment->fresh(['project', 'proposal', 'assignee']), $provider];
    }

    /**
     * @return array{0: User, 1: Assignment, 2: User}
     */
    private function payableAssignment(string $slug = 'payment-shot'): array
    {
        $category = Category::query()->firstOrCreate(['slug' => 'fx-simulation'], [
            'name' => 'FX Simulation',
            'description' => 'Fire, water, and destruction.',
            'sort_order' => 1,
        ]);
        $studio = User::factory()->studio()->create();
        $provider = User::factory()->create();
        $project = Project::query()->create([
            'owner_user_id' => $studio->id,
            'category_id' => $category->id,
            'title' => 'Payment Shot',
            'slug' => $slug,
            'summary' => 'A sequence used to prove simulated checkout.',
            'overview' => 'Overview',
            'requirements' => 'Requirements',
            'project_type' => 'feature',
            'status' => 'open',
            'budget_min' => 800000,
            'budget_max' => 1200000,
            'currency' => 'INR',
            'published_at' => now(),
        ]);
        $proposal = Proposal::query()->create([
            'project_id' => $project->id,
            'user_id' => $provider->id,
            'status' => 'submitted',
            'role_title' => 'Compositor',
            'letter' => 'I can finish the sequence.',
            'estimated_cost' => 640000,
            'currency' => 'INR',
            'payee_type' => 'freelancer',
            'availability' => 'available',
        ]);
        $assignment = app(AssignmentService::class)->accept($proposal, $studio);

        return [$studio, $assignment, $provider];
    }

    private function secondAssignment(User $studio, User $provider, string $slug): Assignment
    {
        $category = Category::query()->firstOrCreate(['slug' => 'fx-simulation'], [
            'name' => 'FX Simulation',
            'description' => 'Fire, water, and destruction.',
            'sort_order' => 1,
        ]);
        $project = Project::query()->create([
            'owner_user_id' => $studio->id,
            'category_id' => $category->id,
            'title' => 'Second Payment Shot',
            'slug' => $slug,
            'summary' => 'A second sequence for a grouped simulated payout.',
            'overview' => 'Overview',
            'requirements' => 'Requirements',
            'project_type' => 'feature',
            'status' => 'open',
            'budget_min' => 800000,
            'budget_max' => 1200000,
            'currency' => 'INR',
            'published_at' => now(),
        ]);
        $proposal = Proposal::query()->create([
            'project_id' => $project->id,
            'user_id' => $provider->id,
            'status' => 'submitted',
            'role_title' => 'Compositor',
            'letter' => 'I can finish the second sequence.',
            'estimated_cost' => 640000,
            'currency' => 'INR',
            'payee_type' => 'freelancer',
            'availability' => 'available',
        ]);

        return app(AssignmentService::class)->accept($proposal, $studio);
    }

    private function historicalUsdAssignment(User $studio): Assignment
    {
        $category = Category::query()->firstOrCreate(['slug' => 'fx-simulation'], [
            'name' => 'FX Simulation',
            'description' => 'Fire, water, and destruction.',
            'sort_order' => 1,
        ]);
        $provider = User::factory()->create();
        $project = Project::query()->create([
            'owner_user_id' => $studio->id,
            'category_id' => $category->id,
            'title' => 'Historical Dollar Shot',
            'slug' => 'historical-dollar-shot',
            'summary' => 'A historical USD assignment that must not be charged.',
            'overview' => 'Overview',
            'requirements' => 'Requirements',
            'project_type' => 'feature',
            'status' => 'assigned',
            'budget_min' => 800000,
            'budget_max' => 1200000,
            'currency' => 'USD',
            'published_at' => now(),
        ]);

        return Assignment::query()->create([
            'project_id' => $project->id,
            'payer_user_id' => $studio->id,
            'assignee_user_id' => $provider->id,
            'payee_type' => 'freelancer',
            'status' => 'active',
            'agreed_budget' => 500000,
            'currency' => 'USD',
            'snapshot_version' => 1,
            'accepted_at' => now(),
        ]);
    }

    private function financeAdmin(): User
    {
        $finance = User::factory()->admin()->create();
        $finance->forceFill(['finance_admin' => true])->save();

        return $finance;
    }
}
