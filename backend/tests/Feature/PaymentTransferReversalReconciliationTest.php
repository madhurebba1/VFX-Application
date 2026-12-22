<?php

namespace Tests\Feature;

use App\Enums\LedgerAccount;
use App\Exceptions\ConflictException;
use App\Models\Assignment;
use App\Models\Category;
use App\Models\CommissionRule;
use App\Models\LedgerEntry;
use App\Models\LedgerPosting;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\Refund;
use App\Models\TransferReversal;
use App\Models\User;
use App\Services\AssignmentService;
use App\Services\CheckoutService;
use App\Services\CommissionRuleService;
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

class PaymentTransferReversalReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_multiple_partial_refunds_then_a_full_refund_create_cumulative_reversals(): void
    {
        [$studio, $assignment] = $this->readyAssignment('multi-partial');
        $payment = $this->capture($studio, $assignment, 'multi-partial');

        app(RefundService::class)->simulate($payment, $studio, 20000, 'partial-one');
        $this->assertTransferState($payment, 'partially_reversed', 558000, 1);

        app(RefundService::class)->simulate($payment->fresh(), $studio, 20000, 'partial-two');
        $this->assertTransferState($payment, 'partially_reversed', 540000, 2);

        app(RefundService::class)->simulate($payment->fresh(), $studio, 600000, 'partial-final');

        $this->assertSame('refunded', $payment->fresh()->status->value);
        $this->assertSame(640000, $payment->fresh()->refunded_paise);
        $this->assertSame(3, Refund::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(3, TransferReversal::query()->where('seller_transfer_id', $payment->transfer->id)->count());
        $this->assertSame(3, TransferReversal::query()->where('seller_transfer_id', $payment->transfer->id)->pluck('refund_id')->unique()->count());
        $this->assertTransferState($payment, 'reversed', 0, 3);
        $this->assertSame(0, $payment->transfer->fresh()->remainingReversiblePaise());
        $this->assertLedgerBalanced($payment);
        $this->assertSame(0, $this->balance($payment, LedgerAccount::GatewayClearing));
        $this->assertSame(0, $this->balance($payment, LedgerAccount::SellerPayable));
        $this->assertSame(0, $this->balance($payment, LedgerAccount::PlatformCommission));
        $this->assertGreaterThanOrEqual(0, $this->balance($payment, LedgerAccount::DisputeClearing));
    }

    public function test_released_transfer_partial_refunds_keep_remaining_payout_amount(): void
    {
        config(['payments.release_rule' => 'simulated-test-rule']);
        [$studio, $assignment] = $this->readyAssignment('released-partial');
        $finance = $this->financeAdmin();
        $payment = $this->capture($studio, $assignment, 'released-partial');
        app(TransferService::class)->release($payment->transfer, $finance);

        app(RefundService::class)->simulate($payment->fresh(), $studio, 20000, 'released-partial-one');
        $this->assertTransferState($payment, 'partially_reversed', 558000, 1);
        $this->assertNotNull($payment->transfer->fresh()->released_at);

        app(RefundService::class)->simulate($payment->fresh(), $studio, 20000, 'released-partial-two');
        $this->assertTransferState($payment, 'partially_reversed', 540000, 2);

        $payout = app(PayoutService::class)->settle($finance, [$payment->transfer->id]);

        $this->assertSame(540000, $payout->amount_paise);
        $this->assertSame(540000, $payout->items()->first()?->amount_paise);
        $this->assertLedgerBalanced($payment);
        $this->assertSame(0, $this->balance($payment, LedgerAccount::SellerPayable));
    }

    public function test_held_partial_refund_can_release_and_pay_only_the_remaining_amount(): void
    {
        config(['payments.release_rule' => 'simulated-test-rule']);
        [$studio, $assignment] = $this->readyAssignment('held-partial-release');
        $finance = $this->financeAdmin();
        $payment = $this->capture($studio, $assignment, 'held-partial-release');

        app(RefundService::class)->simulate($payment, $studio, 20000, 'held-partial');
        $released = app(TransferService::class)->release($payment->transfer->fresh(), $finance);
        $payout = app(PayoutService::class)->settle($finance, [$released->id]);

        $this->assertSame('released', $released->fresh()->status->value);
        $this->assertSame(558000, $payout->amount_paise);
        $this->assertSame(0, $this->balance($payment, LedgerAccount::SellerPayable));
    }

    public function test_full_refund_excludes_the_transfer_from_payout(): void
    {
        config(['payments.release_rule' => 'simulated-test-rule']);
        [$studio, $assignment] = $this->readyAssignment('full-refund-payout');
        $finance = $this->financeAdmin();
        $payment = $this->capture($studio, $assignment, 'full-refund-payout');
        app(TransferService::class)->release($payment->transfer, $finance);
        app(RefundService::class)->simulate($payment->fresh(), $studio, 640000, 'full-before-payout');

        try {
            app(PayoutService::class)->settle($finance, [$payment->transfer->id]);
            $this->fail('A fully reversed transfer must not be paid out.');
        } catch (ConflictException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        $this->assertSame(0, Payout::query()->count());
        $this->assertTransferState($payment, 'reversed', 0, 1);
    }

    public function test_duplicate_refund_key_does_not_create_a_second_reversal(): void
    {
        [$studio, $assignment] = $this->readyAssignment('dup-reversal');
        $payment = $this->capture($studio, $assignment, 'dup-reversal');

        $first = app(RefundService::class)->simulate($payment, $studio, 20000, 'same-partial');
        $second = app(RefundService::class)->simulate($payment->fresh(), $studio, 20000, 'same-partial');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Refund::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(1, TransferReversal::query()->where('refund_id', $first->id)->count());
        $this->assertTransferState($payment, 'partially_reversed', 558000, 1);
    }

    public function test_distinct_refund_keys_each_create_a_reversal(): void
    {
        [$studio, $assignment] = $this->readyAssignment('distinct-keys');
        $payment = $this->capture($studio, $assignment, 'distinct-keys');

        $first = app(RefundService::class)->simulate($payment, $studio, 20000, 'key-one');
        $second = app(RefundService::class)->simulate($payment->fresh(), $studio, 20000, 'key-two');

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, TransferReversal::query()->count());
        $this->assertTransferState($payment, 'partially_reversed', 540000, 2);
    }

    public function test_refund_reversal_and_ledger_roll_back_together(): void
    {
        [$studio, $assignment] = $this->readyAssignment('rollback-refund');
        $payment = $this->capture($studio, $assignment, 'rollback-refund');

        DB::unprepared("CREATE TRIGGER transfer_reversals_force_fail BEFORE INSERT ON transfer_reversals BEGIN SELECT RAISE(ABORT, 'forced reversal failure'); END");

        try {
            app(RefundService::class)->simulate($payment, $studio, 20000, 'rollback-key');
            $this->fail('A failed reversal must roll back the refund.');
        } catch (\Throwable $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        $this->assertSame(0, Refund::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(0, TransferReversal::query()->count());
        $this->assertSame(0, LedgerPosting::query()->where('payment_id', $payment->id)->where('event_type', 'refund')->count());
        $this->assertSame('captured', $payment->fresh()->status->value);
        $this->assertSame(0, $payment->fresh()->refunded_paise);
        $this->assertSame('held', $payment->transfer->fresh()->status->value);
        $this->assertSame(576000, $payment->transfer->fresh()->amount_paise);
        $this->assertLedgerBalanced($payment);
    }

    public function test_paid_out_transfer_cannot_be_refunded(): void
    {
        config(['payments.release_rule' => 'simulated-test-rule']);
        [$studio, $assignment] = $this->readyAssignment('paid-out-refund');
        $finance = $this->financeAdmin();
        $payment = $this->capture($studio, $assignment, 'paid-out-refund');
        app(TransferService::class)->release($payment->transfer, $finance);
        app(PayoutService::class)->settle($finance, [$payment->transfer->id]);

        try {
            app(RefundService::class)->simulate($payment->fresh(), $studio, 20000, 'after-payout');
            $this->fail('A paid-out transfer must not be refunded.');
        } catch (ConflictException $exception) {
            $this->assertStringContainsString('paid-out', $exception->getMessage());
        }

        $this->assertSame(0, Refund::query()->count());
        $this->assertSame('captured', $payment->fresh()->status->value);
    }

    public function test_concurrent_partial_refunds_do_not_overspend_the_transfer(): void
    {
        $database = sys_get_temp_dir().DIRECTORY_SEPARATOR.'rebba-concurrent-refunds.sqlite';
        if (is_file($database)) {
            unlink($database);
        }
        touch($database);

        $prepare = $this->runPhpScript(base_path('tests/Support/concurrent_financial_prepare.php'), [$database]);
        $ready = json_decode($prepare, true);
        $this->assertIsArray($ready, $prepare);

        $worker = base_path('tests/Support/concurrent_refund_worker.php');
        $first = $this->startPhpScript($worker, [$database, (string) $ready['payment_id'], (string) $ready['studio_id'], '400000', 'race-a']);
        $second = $this->startPhpScript($worker, [$database, (string) $ready['payment_id'], (string) $ready['studio_id'], '400000', 'race-b']);
        $outA = $this->finishPhpScript($first);
        $outB = $this->finishPhpScript($second);

        $pdo = new \PDO('sqlite:'.$database);
        $refunded = (int) $pdo->query('select refunded_paise from payments where id = '.(int) $ready['payment_id'])->fetchColumn();
        $refundCount = (int) $pdo->query('select count(*) from refunds')->fetchColumn();
        $reversalCount = (int) $pdo->query('select count(*) from transfer_reversals')->fetchColumn();
        $transferAmount = (int) $pdo->query('select amount_paise from seller_transfers where id = '.(int) $ready['transfer_id'])->fetchColumn();
        $reversed = (int) $pdo->query('select coalesce(sum(amount_paise), 0) from transfer_reversals')->fetchColumn();
        $pdo = null;
        if (is_file($database)) {
            unlink($database);
        }

        $combined = $outA."\n".$outB;
        $this->assertLessThanOrEqual(640000, $refunded, $combined);
        $this->assertSame($refundCount, $reversalCount, $combined);
        $this->assertLessThanOrEqual(576000, $reversed, $combined);
        $this->assertSame(576000 - $reversed, $transferAmount, $combined);
        $this->assertGreaterThanOrEqual(1, $refundCount, $combined);
    }

    public function test_concurrent_refund_and_payout_do_not_overspend_the_transfer(): void
    {
        $database = sys_get_temp_dir().DIRECTORY_SEPARATOR.'rebba-concurrent-refund-payout.sqlite';
        if (is_file($database)) {
            unlink($database);
        }
        touch($database);

        $prepare = $this->runPhpScript(base_path('tests/Support/concurrent_financial_prepare.php'), [$database, 'release']);
        $ready = json_decode($prepare, true);
        $this->assertIsArray($ready, $prepare);

        $refund = $this->startPhpScript(base_path('tests/Support/concurrent_refund_worker.php'), [
            $database,
            (string) $ready['payment_id'],
            (string) $ready['studio_id'],
            '640000',
            'race-refund',
        ]);
        $payout = $this->startPhpScript(base_path('tests/Support/concurrent_payout_worker.php'), [
            $database,
            (string) $ready['transfer_id'],
            (string) $ready['finance_id'],
        ]);
        $refundOut = $this->finishPhpScript($refund);
        $payoutOut = $this->finishPhpScript($payout);

        $pdo = new \PDO('sqlite:'.$database);
        $refundCount = (int) $pdo->query('select count(*) from refunds')->fetchColumn();
        $payoutCount = (int) $pdo->query('select count(*) from payouts')->fetchColumn();
        $reversalCount = (int) $pdo->query('select count(*) from transfer_reversals')->fetchColumn();
        $paymentStatus = (string) $pdo->query('select status from payments where id = '.(int) $ready['payment_id'])->fetchColumn();
        $transferStatus = (string) $pdo->query('select status from seller_transfers where id = '.(int) $ready['transfer_id'])->fetchColumn();
        $pdo = null;
        if (is_file($database)) {
            unlink($database);
        }

        $combined = $refundOut."\n".$payoutOut;
        $this->assertFalse($refundCount > 0 && $payoutCount > 0, $combined);
        $this->assertTrue($refundCount === 1 || $payoutCount === 1, $combined);

        if ($refundCount === 1) {
            $this->assertSame(1, $reversalCount, $combined);
            $this->assertSame('refunded', $paymentStatus, $combined);
            $this->assertSame('reversed', $transferStatus, $combined);
            $this->assertSame(0, $payoutCount, $combined);
        } else {
            $this->assertSame(0, $refundCount, $combined);
            $this->assertSame(0, $reversalCount, $combined);
            $this->assertSame('captured', $paymentStatus, $combined);
        }
    }

    private function capture(User $studio, Assignment $assignment, string $key): Payment
    {
        $intent = app(CheckoutService::class)->start($assignment, $studio, $key);
        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');

        return app(PaymentStateService::class)->confirm($intent->fresh(), $studio)->payment;
    }

    /**
     * @return array{0: User, 1: Assignment}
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

        return [$studio, $assignment->fresh(['project', 'proposal', 'assignee'])];
    }

    private function financeAdmin(): User
    {
        $finance = User::factory()->admin()->create();
        $finance->forceFill(['finance_admin' => true])->save();

        return $finance;
    }

    private function assertTransferState(Payment $payment, string $status, int $amount, int $reversals): void
    {
        $transfer = $payment->transfer->fresh();
        $this->assertSame($status, $transfer->status->value);
        $this->assertSame($amount, $transfer->amount_paise);
        $this->assertSame($reversals, $transfer->reversals()->count());
        $this->assertSame($amount, $transfer->remainingReversiblePaise());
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
