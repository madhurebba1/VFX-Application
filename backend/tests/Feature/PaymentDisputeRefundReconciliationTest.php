<?php

namespace Tests\Feature;

use App\Enums\LedgerAccount;
use App\Enums\OrganizationRole;
use App\Exceptions\ConflictException;
use App\Models\Assignment;
use App\Models\Category;
use App\Models\CommissionRule;
use App\Models\Dispute;
use App\Models\LedgerEntry;
use App\Models\LedgerPosting;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Payment;
use App\Models\PaymentAuditLog;
use App\Models\PaymentIntent;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\Refund;
use App\Models\User;
use App\Services\AssignmentService;
use App\Services\CheckoutService;
use App\Services\CommissionRuleService;
use App\Services\DisputeService;
use App\Services\LedgerService;
use App\Services\PaymentStateService;
use App\Services\RefundService;
use App\Services\SellerAccountService;
use App\Services\TransferService;
use App\Support\Payments\FakePaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentDisputeRefundReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_refund_after_a_lost_dispute_clears_dispute_accounts(): void
    {
        [$studio, $assignment] = $this->readyAssignment('lost-full');
        $finance = $this->financeAdmin();
        $payment = $this->capture($studio, $assignment, 'lost-full');
        $dispute = app(DisputeService::class)->open($payment, $studio);
        app(DisputeService::class)->resolve($dispute, $finance, 'lost');

        $refund = app(RefundService::class)->simulate($payment->fresh(), $studio, 640000, 'lost-full-refund');
        $replay = app(RefundService::class)->simulate($payment->fresh(), $studio, 640000, 'lost-full-refund');

        $this->assertSame($refund->id, $replay->id);
        $this->assertSame('refunded', $payment->fresh()->status->value);
        $this->assertSame('lost', $dispute->fresh()->outcome);
        $this->assertSame('resolved', $dispute->fresh()->status);
        $this->assertSame(1, Refund::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(1, LedgerPosting::query()->where('payment_id', $payment->id)->where('event_type', 'refund')->count());
        $this->assertSame(0, LedgerPosting::query()->where('payment_id', $payment->id)->where('event_type', 'dispute_won')->count());
        $this->assertLedgerBalanced($payment);
        $this->assertSame(0, $this->balance($payment, LedgerAccount::GatewayClearing));
        $this->assertSame(0, $this->balance($payment, LedgerAccount::DisputeClearing));
        $this->assertSame(0, $this->balance($payment, LedgerAccount::SellerPayable));
        $this->assertSame(0, $this->balance($payment, LedgerAccount::PlatformCommission));
        $this->assertSame(
            LedgerAccount::DisputeClearing->value,
            LedgerPosting::query()->where('reason', $refund->reference)->first()?->entries()->where('side', 'credit')->where('amount_paise', 640000)->value('account')
        );
    }

    public function test_partial_refund_after_a_lost_dispute_keeps_remaining_withhold(): void
    {
        [$studio, $assignment] = $this->readyAssignment('lost-partial');
        $finance = $this->financeAdmin();
        $payment = $this->capture($studio, $assignment, 'lost-partial');
        $dispute = app(DisputeService::class)->open($payment, $studio);
        app(DisputeService::class)->resolve($dispute, $finance, 'lost');

        app(RefundService::class)->simulate($payment->fresh(), $studio, 20000, 'lost-partial-refund');

        $this->assertSame('disputed', $payment->fresh()->status->value);
        $this->assertSame(20000, $payment->fresh()->refunded_paise);
        $this->assertSame('lost', $dispute->fresh()->outcome);
        $this->assertLedgerBalanced($payment);
        $this->assertSame(0, $this->balance($payment, LedgerAccount::GatewayClearing));
        $this->assertSame(620000, $this->balance($payment, LedgerAccount::DisputeClearing));
        $this->assertSame(-558000, $this->balance($payment, LedgerAccount::SellerPayable));
        $this->assertSame(-62000, $this->balance($payment, LedgerAccount::PlatformCommission));

        config(['payments.release_rule' => 'simulated-test-rule']);
        try {
            app(TransferService::class)->release($payment->transfer->fresh(), $finance);
            $this->fail('A lost dispute must keep the remaining hold blocked after a partial refund.');
        } catch (ConflictException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }
        $this->assertNotSame('released', $payment->transfer->fresh()->status->value);
    }

    public function test_refund_while_a_dispute_is_open_does_not_fabricate_an_outcome(): void
    {
        [$studio, $assignment] = $this->readyAssignment('open-refund');
        $payment = $this->capture($studio, $assignment, 'open-refund');
        $dispute = app(DisputeService::class)->open($payment, $studio);

        app(RefundService::class)->simulate($payment->fresh(), $studio, 640000, 'open-full-refund');

        $this->assertSame('refunded', $payment->fresh()->status->value);
        $this->assertSame('resolved', $dispute->fresh()->status);
        $this->assertSame('refund_settled', $dispute->fresh()->outcome);
        $this->assertSame(0, LedgerPosting::query()->where('payment_id', $payment->id)->where('event_type', 'dispute_won')->count());
        $this->assertTrue(PaymentAuditLog::query()->where('action', 'dispute_refund_settled')->exists());
        $this->assertLedgerBalanced($payment);
        $this->assertSame(0, $this->balance($payment, LedgerAccount::GatewayClearing));
        $this->assertSame(0, $this->balance($payment, LedgerAccount::DisputeClearing));
        $this->assertSame(0, $this->balance($payment, LedgerAccount::SellerPayable));
        $this->assertSame(0, $this->balance($payment, LedgerAccount::PlatformCommission));
    }

    public function test_partial_refund_while_a_dispute_is_open_keeps_the_dispute_open(): void
    {
        [$studio, $assignment] = $this->readyAssignment('open-partial');
        $finance = $this->financeAdmin();
        $payment = $this->capture($studio, $assignment, 'open-partial');
        $dispute = app(DisputeService::class)->open($payment, $studio);

        app(RefundService::class)->simulate($payment->fresh(), $studio, 20000, 'open-partial-refund');

        $this->assertSame('disputed', $payment->fresh()->status->value);
        $this->assertSame('open', $dispute->fresh()->status);
        $this->assertNull($dispute->fresh()->outcome);
        $this->assertSame(0, LedgerPosting::query()->where('payment_id', $payment->id)->where('event_type', 'dispute_won')->count());
        $this->assertLedgerBalanced($payment);
        $this->assertSame(620000, $this->balance($payment, LedgerAccount::DisputeClearing));

        app(DisputeService::class)->resolve($dispute->fresh(), $finance, 'won');

        $this->assertSame('partially_refunded', $payment->fresh()->status->value);
        $this->assertSame('won', $dispute->fresh()->outcome);
        $this->assertSame(0, $this->balance($payment, LedgerAccount::DisputeClearing));
        $this->assertSame(620000, $this->balance($payment, LedgerAccount::GatewayClearing));
        $this->assertLedgerBalanced($payment);
    }

    public function test_finance_outcome_after_a_full_refund_does_not_fail_on_payment_status(): void
    {
        [$studio, $assignment] = $this->readyAssignment('outcome-after-refund');
        $finance = $this->financeAdmin();
        $payment = $this->capture($studio, $assignment, 'outcome-after-refund');
        $dispute = app(DisputeService::class)->open($payment, $studio);
        app(RefundService::class)->simulate($payment->fresh(), $studio, 640000, 'outcome-refund');

        $resolved = app(DisputeService::class)->resolve($dispute->fresh(), $finance, 'won');

        $this->assertSame('resolved', $resolved->status);
        $this->assertSame('refund_settled', $resolved->outcome);
        $this->assertSame('refunded', $payment->fresh()->status->value);
        $this->assertSame(1, Dispute::query()->where('payment_id', $payment->id)->count());
    }

    public function test_duplicate_refund_requests_do_not_create_a_second_posting(): void
    {
        [$studio, $assignment] = $this->readyAssignment('dup-refund');
        $finance = $this->financeAdmin();
        $payment = $this->capture($studio, $assignment, 'dup-refund');
        $dispute = app(DisputeService::class)->open($payment, $studio);
        app(DisputeService::class)->resolve($dispute, $finance, 'lost');

        $first = app(RefundService::class)->simulate($payment->fresh(), $studio, 640000, 'dup-lost-refund');
        $second = app(RefundService::class)->simulate($payment->fresh(), $studio, 640000, 'dup-lost-refund');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Refund::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(1, LedgerPosting::query()->where('payment_id', $payment->id)->where('event_type', 'refund')->count());
        $this->assertLedgerBalanced($payment);
    }

    public function test_duplicate_dispute_open_does_not_post_a_second_hold(): void
    {
        [$studio, $assignment] = $this->readyAssignment('dup-dispute');
        $payment = $this->capture($studio, $assignment, 'dup-dispute');
        app(DisputeService::class)->open($payment, $studio);

        try {
            app(DisputeService::class)->open($payment->fresh(), $studio);
            $this->fail('A second dispute must not open while the payment is already disputed.');
        } catch (ConflictException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        $this->assertSame(1, Dispute::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(1, LedgerPosting::query()->where('payment_id', $payment->id)->where('event_type', 'dispute')->count());
        $this->assertLedgerBalanced($payment);
        $this->assertSame(640000, $this->balance($payment, LedgerAccount::DisputeClearing));
    }

    public function test_hiring_organization_manager_can_replay_the_same_checkout_key(): void
    {
        [$owner, $manager, $assignment] = $this->organizationAssignment('org-replay');

        $opened = app(CheckoutService::class)->start($assignment, $manager, 'org-key');
        $replayed = app(CheckoutService::class)->start($assignment->fresh(['project', 'proposal']), $manager, 'org-key');
        $ownerReplay = app(CheckoutService::class)->start($assignment->fresh(['project', 'proposal']), $owner, 'org-key');

        $this->assertSame($opened->id, $replayed->id);
        $this->assertSame($opened->id, $ownerReplay->id);
        $this->assertSame($owner->id, $opened->payer_user_id);
        $this->assertSame(1, PaymentIntent::query()->count());

        $this->actingAs($manager, 'sanctum')
            ->postJson('/api/v1/assignments/'.$assignment->id.'/checkout', ['idempotency_key' => 'org-key'])
            ->assertCreated()
            ->assertJsonPath('data.id', $opened->id);
    }

    public function test_unauthorized_user_cannot_replay_or_read_another_checkout(): void
    {
        [$owner, $manager, $assignment, $provider] = $this->organizationAssignment('org-deny');
        $intent = app(CheckoutService::class)->start($assignment, $manager, 'secret-key');
        $stranger = User::factory()->studio()->create();

        $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/assignments/'.$assignment->id.'/checkout', ['idempotency_key' => 'secret-key'])
            ->assertStatus(409)
            ->assertJsonMissing(['id' => $intent->id]);

        $this->actingAs($stranger, 'sanctum')
            ->postJson('/api/v1/assignments/'.$assignment->id.'/checkout', ['idempotency_key' => 'secret-key'])
            ->assertStatus(409)
            ->assertJsonMissing(['reference' => $intent->reference]);

        $this->assertSame(1, PaymentIntent::query()->count());
        $this->assertSame($owner->id, $intent->payer_user_id);
    }

    public function test_concurrent_manager_checkout_replay_returns_one_intent(): void
    {
        $database = sys_get_temp_dir().DIRECTORY_SEPARATOR.'rebba-concurrent-org-replay.sqlite';
        if (is_file($database)) {
            unlink($database);
        }
        touch($database);

        $prepare = $this->runPhpScript(base_path('tests/Support/concurrent_org_checkout_prepare.php'), [$database]);
        $ready = json_decode($prepare, true);
        $this->assertIsArray($ready, $prepare);

        $worker = base_path('tests/Support/concurrent_checkout_worker.php');
        $first = $this->startPhpScript($worker, [$database, (string) $ready['assignment_id'], (string) $ready['user_id'], 'same-replay']);
        $second = $this->startPhpScript($worker, [$database, (string) $ready['assignment_id'], (string) $ready['user_id'], 'same-replay']);
        $outA = $this->finishPhpScript($first);
        $outB = $this->finishPhpScript($second);

        $pdo = new \PDO('sqlite:'.$database);
        $count = (int) $pdo->query('select count(*) from payment_intents')->fetchColumn();
        $ids = $pdo->query('select id from payment_intents')->fetchAll(\PDO::FETCH_COLUMN);
        $pdo = null;
        if (is_file($database)) {
            unlink($database);
        }

        $combined = $outA."\n".$outB;
        $decodedA = json_decode(trim($outA), true);
        $decodedB = json_decode(trim($outB), true);
        $successIds = [];
        foreach ([$decodedA, $decodedB] as $decoded) {
            if (($decoded['ok'] ?? false) === true) {
                $successIds[] = $decoded['intent_id'] ?? null;
            }
        }

        $this->assertSame(1, $count, $combined);
        $this->assertNotEmpty($successIds, $combined);
        $this->assertSame([(int) $ids[0]], array_values(array_unique(array_map('intval', $successIds))), $combined);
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

    /**
     * @return array{0: User, 1: User, 2: Assignment, 3: User}
     */
    private function organizationAssignment(string $slug): array
    {
        $category = Category::query()->firstOrCreate(['slug' => 'fx-simulation'], [
            'name' => 'FX Simulation',
            'description' => 'Fire, water, and destruction.',
            'sort_order' => 1,
        ]);
        $owner = User::factory()->studio()->create();
        $manager = User::factory()->studio()->create();
        $organization = Organization::query()->create([
            'name' => 'Hiring Org',
            'slug' => $slug.'-org',
            'type' => 'vfx_studio',
        ]);
        OrganizationMember::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => OrganizationRole::Owner,
            'is_primary' => true,
        ]);
        OrganizationMember::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $manager->id,
            'role' => OrganizationRole::Admin,
            'is_primary' => false,
        ]);
        $provider = User::factory()->create();
        $project = Project::query()->create([
            'owner_user_id' => $owner->id,
            'organization_id' => $organization->id,
            'category_id' => $category->id,
            'title' => 'Org Payment Shot',
            'slug' => $slug,
            'summary' => 'A sequence used to prove manager checkout replay.',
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
        $assignment = app(AssignmentService::class)->accept($proposal, $owner);
        $finance = $this->financeAdmin();
        $seller = app(SellerAccountService::class)->startFreelancer($provider);
        app(SellerAccountService::class)->applySimulatedVerification($seller, $finance, 'active');

        if (! CommissionRule::query()->where('active', true)->whereNotNull('rate_bps')->exists()) {
            app(CommissionRuleService::class)->activate($finance, 1, 1000);
        }

        return [$owner, $manager, $assignment->fresh(['project', 'proposal', 'assignee']), $provider];
    }

    private function financeAdmin(): User
    {
        $finance = User::factory()->admin()->create();
        $finance->forceFill(['finance_admin' => true])->save();

        return $finance;
    }

    private function balance(Payment $payment, LedgerAccount $account): int
    {
        return app(LedgerService::class)->accountBalance($payment->fresh(), $account);
    }

    private function assertLedgerBalanced(Payment $payment): void
    {
        $rows = LedgerEntry::query()
            ->whereIn('ledger_posting_id', LedgerPosting::query()->where('payment_id', $payment->id)->pluck('id'))
            ->get();
        $debit = (int) $rows->where('side', 'debit')->sum('amount_paise');
        $credit = (int) $rows->where('side', 'credit')->sum('amount_paise');
        $this->assertSame($debit, $credit);
        $this->assertGreaterThan(0, $debit);
    }

    /**
     * @param  list<string>  $arguments
     */
    private function runPhpScript(string $script, array $arguments): string
    {
        return $this->finishPhpScript($this->startPhpScript($script, $arguments));
    }

    /**
     * @param  list<string>  $arguments
     * @return array{0: resource, 1: array<int, resource>}
     */
    private function startPhpScript(string $script, array $arguments): array
    {
        $command = array_merge([PHP_BINARY, $script], $arguments);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);

        return [$process, $pipes];
    }

    /**
     * @param  array{0: resource, 1: array<int, resource>}  $handle
     */
    private function finishPhpScript(array $handle): string
    {
        [$process, $pipes] = $handle;
        $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return $output;
    }
}
