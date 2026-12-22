<?php

namespace Tests\Feature;

use App\Exceptions\ConflictException;
use App\Models\Assignment;
use App\Models\Category;
use App\Models\CommissionRule;
use App\Models\Payment;
use App\Models\PaymentIntent;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\AssignmentService;
use App\Services\CheckoutService;
use App\Services\CommissionRuleService;
use App\Services\DisputeService;
use App\Services\PaymentStateService;
use App\Services\PayoutService;
use App\Services\RefundService;
use App\Services\SellerAccountService;
use App\Services\TransferService;
use App\Support\Payments\FakePaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentFinancialMatrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_hiring_studio_can_checkout_confirm_and_read_the_captured_payment(): void
    {
        [$studio, $assignment] = $this->readyAssignment('matrix-hire');
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'matrix-hire');
        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');

        $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/payment-intents/'.$intent->id.'/confirm')
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'captured');

        $payment = Payment::query()->firstOrFail();

        $this->actingAs($studio, 'sanctum')
            ->getJson('/api/v1/payments/'.$payment->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'captured')
            ->assertJsonPath('data.amount_paise', 640000);
    }

    public function test_seller_can_read_assignment_payment_but_cannot_refund_or_payout(): void
    {
        [$studio, $assignment, $provider] = $this->readyAssignment('matrix-seller');
        $finance = $this->financeAdmin();
        $payment = $this->capture($studio, $assignment, 'matrix-seller');

        $this->actingAs($provider, 'sanctum')
            ->getJson('/api/v1/payments/'.$payment->id)
            ->assertOk();

        $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->id.'/refunds', [
                'amount_paise' => 20000,
                'idempotency_key' => 'seller-refund',
            ])
            ->assertStatus(409);

        $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/finance/payouts', ['transfer_ids' => [$payment->transfer->id]])
            ->assertStatus(409);

        $this->actingAs($finance, 'sanctum')
            ->getJson('/api/v1/payments/'.$payment->id)
            ->assertOk();

        $this->assertSame(0, $payment->fresh()->refunded_paise);
        $this->assertSame('held', $payment->transfer->fresh()->status->value);
    }

    public function test_unauthorized_checkout_refund_and_browser_capture_are_rejected(): void
    {
        [$studio, $assignment] = $this->readyAssignment('matrix-deny');
        $stranger = User::factory()->studio()->create();
        $payment = $this->capture($studio, $assignment, 'matrix-deny');

        $this->actingAs($stranger, 'sanctum')
            ->postJson('/api/v1/assignments/'.$assignment->id.'/checkout', ['idempotency_key' => 'stranger'])
            ->assertStatus(409);

        $this->actingAs($stranger, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->id.'/refunds', [
                'amount_paise' => 20000,
                'idempotency_key' => 'stranger-refund',
            ])
            ->assertStatus(409);

        $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/payments/'.$payment->id.'/capture')
            ->assertForbidden();

        $this->assertSame('captured', $payment->fresh()->status->value);
        $this->assertSame(0, $payment->fresh()->refunded_paise);
    }

    public function test_invalid_webhook_signature_and_confirm_without_provider_payment_fail_closed(): void
    {
        [$studio, $assignment] = $this->readyAssignment('matrix-webhook');
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'matrix-webhook');

        $this->postJson('/api/v1/webhooks/payments/fake', ['order_reference' => $intent->provider_order_reference], [
            'X-Payment-Signature' => 'invalid',
            'X-Payment-Event-Id' => 'evt-invalid',
            'X-Payment-Event-Type' => 'payment.captured',
        ])->assertStatus(400);

        $this->assertSame(0, WebhookEvent::query()->count());
        $this->assertSame(0, Payment::query()->count());

        try {
            app(PaymentStateService::class)->confirm($intent->fresh(), $studio);
            $this->fail('Confirm must fail without a provider payment.');
        } catch (ConflictException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        $this->assertSame('open', $intent->fresh()->status->value);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_failed_provider_payment_does_not_capture(): void
    {
        [$studio, $assignment] = $this->readyAssignment('matrix-fail');
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'matrix-fail');
        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'failed');
        $confirmed = app(PaymentStateService::class)->confirm($intent->fresh(), $studio);

        $this->assertSame('failed', $confirmed->status->value);
        $this->assertSame(0, Payment::query()->count());
        $this->assertNull($confirmed->payment);
    }

    public function test_finance_can_refund_release_and_record_a_dispute_outcome(): void
    {
        config(['payments.release_rule' => 'simulated-test-rule']);
        [$studio, $assignment] = $this->readyAssignment('matrix-finance');
        $finance = $this->financeAdmin();
        $payment = $this->capture($studio, $assignment, 'matrix-finance');

        $this->actingAs($finance, 'sanctum')
            ->postJson('/api/v1/payments/'.$payment->id.'/refunds', [
                'amount_paise' => 20000,
                'idempotency_key' => 'finance-partial',
            ])
            ->assertCreated();

        $this->assertSame('partially_refunded', $payment->fresh()->status->value);
        $this->assertSame(558000, $payment->transfer->fresh()->amount_paise);

        $released = app(TransferService::class)->release($payment->transfer->fresh(), $finance);
        $this->assertSame('released', $released->status->value);

        [$secondStudio, $secondAssignment] = $this->readyAssignment('matrix-finance-two');
        $second = $this->capture($secondStudio, $secondAssignment, 'matrix-finance-two');
        $dispute = app(DisputeService::class)->open($second, $secondStudio);
        app(DisputeService::class)->resolve($dispute, $finance, 'won');
        $this->assertSame('captured', $second->fresh()->status->value);
        $this->assertSame('won', $dispute->fresh()->outcome);
    }

    public function test_platform_admin_cannot_release_or_settle(): void
    {
        config(['payments.release_rule' => 'simulated-test-rule']);
        [$studio, $assignment] = $this->readyAssignment('matrix-admin');
        $admin = User::factory()->admin()->create();
        $payment = $this->capture($studio, $assignment, 'matrix-admin');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/finance/transfers/'.$payment->transfer->id.'/release')
            ->assertStatus(409);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/finance/payouts', ['transfer_ids' => [$payment->transfer->id]])
            ->assertStatus(409);

        $this->assertSame('held', $payment->transfer->fresh()->status->value);
        $this->assertFalse($admin->fresh()->isFinanceAdmin());
    }

    public function test_duplicate_checkout_key_returns_the_same_intent(): void
    {
        [$studio, $assignment] = $this->readyAssignment('matrix-dup-checkout');
        $first = app(CheckoutService::class)->start($assignment, $studio, 'same-checkout');
        $second = app(CheckoutService::class)->start($assignment->fresh(['project', 'proposal']), $studio, 'same-checkout');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, PaymentIntent::query()->count());
    }

    private function capture(User $studio, Assignment $assignment, string $key): Payment
    {
        $intent = app(CheckoutService::class)->start($assignment, $studio, $key);
        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');

        return app(PaymentStateService::class)->confirm($intent->fresh(), $studio)->payment;
    }

    /**
     * @return array{0: User, 1: Assignment, 2: User}
     */
    private function readyAssignment(string $slug): array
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
        $finance = $this->financeAdmin();
        $seller = app(SellerAccountService::class)->startFreelancer($provider);
        app(SellerAccountService::class)->applySimulatedVerification($seller, $finance, 'active');

        if (! CommissionRule::query()->where('active', true)->whereNotNull('rate_bps')->exists()) {
            app(CommissionRuleService::class)->activate($finance, 1, 1000);
        }

        return [$studio, $assignment->fresh(['project', 'proposal', 'assignee']), $provider];
    }

    private function financeAdmin(): User
    {
        $finance = User::factory()->admin()->create();
        $finance->forceFill(['finance_admin' => true])->save();

        return $finance;
    }
}
