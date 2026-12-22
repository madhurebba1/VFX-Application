<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Exceptions\ConflictException;
use App\Exceptions\IntegrationUnavailableException;
use App\Models\Assignment;
use App\Models\Category;
use App\Models\CommissionRule;
use App\Models\LedgerPosting;
use App\Models\Payment;
use App\Models\PaymentAuditLog;
use App\Models\PaymentIntent;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\Refund;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\AssignmentService;
use App\Services\CheckoutService;
use App\Services\CommissionRuleService;
use App\Services\DisputeService;
use App\Services\LedgerService;
use App\Services\PaymentStateService;
use App\Services\RefundService;
use App\Services\SellerAccountService;
use App\Services\TransferService;
use App\Services\WebhookService;
use App\Support\Payments\FakePaymentGateway;
use App\Support\Payments\PaymentAdapterGuard;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaymentSecurityRemediationTest extends TestCase
{
    use RefreshDatabase;

    public function test_testing_environment_can_use_the_explicit_fake_adapter(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('fake', config('payments.provider'));
        PaymentAdapterGuard::assertUsable();
        $this->assertInstanceOf(FakePaymentGateway::class, app(PaymentGateway::class));
    }

    public function test_production_rejects_the_fake_adapter(): void
    {
        $this->app['env'] = 'production';
        config(['payments.provider' => 'fake']);

        try {
            PaymentAdapterGuard::assertUsable();
            $this->fail('Production must reject the fake adapter.');
        } catch (IntegrationUnavailableException $exception) {
            $this->assertStringContainsString('cannot run in production', $exception->getMessage());
        }

        $this->app['env'] = 'testing';
        [$studio, $assignment] = $this->readyAssignment('prod-fake');
        $this->app['env'] = 'production';
        config(['payments.provider' => 'fake']);
        $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/assignments/'.$assignment->id.'/checkout', ['idempotency_key' => 'prod-1'])
            ->assertStatus(503)
            ->assertJsonFragment(['message' => 'The simulated payment adapter cannot run in production.']);
        $this->assertDatabaseCount('payment_intents', 0);
    }

    public function test_missing_provider_configuration_fails_closed(): void
    {
        config(['payments.provider' => null]);

        try {
            PaymentAdapterGuard::assertUsable();
            $this->fail('An empty payment provider must fail closed.');
        } catch (IntegrationUnavailableException $exception) {
            $this->assertStringContainsString('configured explicitly', $exception->getMessage());
        }
    }

    public function test_a_signed_webhook_cannot_forge_capture_evidence(): void
    {
        [$studio, $assignment] = $this->readyAssignment('forged-hook');
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'forged-1');
        $body = json_encode(['order_reference' => $intent->provider_order_reference], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $body, 'test-simulated-webhook-secret');

        $this->call('POST', '/api/v1/webhooks/payments/fake', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYMENT_SIGNATURE' => $signature,
            'HTTP_X_PAYMENT_EVENT_ID' => 'evt-forged',
            'HTTP_X_PAYMENT_EVENT_TYPE' => 'payment.captured',
        ], $body)->assertOk()->assertJsonPath('data.status', 'failed');

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(0, DB::table('fake_gateway_records')->where('kind', 'payment')->count());
        $this->assertSame('failed', WebhookEvent::query()->first()?->status);
    }

    public function test_a_webhook_captures_only_after_an_independent_provider_fetch(): void
    {
        [$studio, $assignment] = $this->readyAssignment('fetch-hook');
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'fetch-1');
        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');
        $body = json_encode(['order_reference' => $intent->provider_order_reference], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $body, 'test-simulated-webhook-secret');

        $this->call('POST', '/api/v1/webhooks/payments/fake', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYMENT_SIGNATURE' => $signature,
            'HTTP_X_PAYMENT_EVENT_ID' => 'evt-fetch',
            'HTTP_X_PAYMENT_EVENT_TYPE' => 'payment.captured',
        ], $body)->assertOk()->assertJsonPath('data.status', 'processed');

        $this->call('POST', '/api/v1/webhooks/payments/fake', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYMENT_SIGNATURE' => $signature,
            'HTTP_X_PAYMENT_EVENT_ID' => 'evt-fetch',
            'HTTP_X_PAYMENT_EVENT_TYPE' => 'payment.captured',
        ], $body)->assertOk();

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_capture_rejects_a_changed_snapshot(): void
    {
        [$studio, $assignment] = $this->readyAssignment('capture-mismatch');
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'snap-1');
        DB::table('assignments')->where('id', $assignment->id)->update(['agreed_budget' => 100]);
        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');

        try {
            app(PaymentStateService::class)->confirm($intent->fresh(), $studio);
            $this->fail('Capture must reject a changed assignment snapshot.');
        } catch (ConflictException $exception) {
            $this->assertStringContainsString('snapshot', $exception->getMessage());
        }

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_capture_rejects_a_usd_assignment_and_ignores_the_project_budget(): void
    {
        [$studio, $assignment] = $this->readyAssignment('capture-usd');
        $assignment->project->update(['budget_max' => 1]);
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'usd-capture');
        DB::table('assignments')->where('id', $assignment->id)->update(['currency' => 'USD']);
        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');

        try {
            app(PaymentStateService::class)->confirm($intent->fresh(), $studio);
            $this->fail('Capture must reject a USD assignment.');
        } catch (ConflictException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(640000, $intent->fresh()->amount_paise);
    }

    public function test_idempotency_keys_are_scoped_to_the_payer_and_assignment(): void
    {
        [$studioA, $assignmentA] = $this->readyAssignment('idem-a');
        [$studioB, $assignmentB] = $this->readyAssignment('idem-b');

        $first = app(CheckoutService::class)->start($assignmentA, $studioA, 'shared-key');
        $second = app(CheckoutService::class)->start($assignmentB, $studioB, 'shared-key');
        $replay = app(CheckoutService::class)->start($assignmentA, $studioA, 'shared-key');

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame($first->id, $replay->id);
        $this->assertSame($assignmentA->id, $first->assignment_id);
        $this->assertSame($assignmentB->id, $second->assignment_id);
        $this->assertDatabaseCount('payment_intents', 2);
    }

    public function test_concurrent_checkout_creates_only_one_open_intent(): void
    {
        $database = sys_get_temp_dir().DIRECTORY_SEPARATOR.'rebba-concurrent-checkout.sqlite';
        if (is_file($database)) {
            unlink($database);
        }
        touch($database);

        $php = PHP_BINARY;
        $prepare = $this->runPhpScript(base_path('tests/Support/concurrent_checkout_prepare.php'), [$database]);
        $ready = json_decode($prepare, true);
        $this->assertIsArray($ready, $prepare);
        $this->assertSame($database, $ready['database'] ?? null, $prepare);

        $worker = base_path('tests/Support/concurrent_checkout_worker.php');
        $first = $this->startPhpScript($worker, [$database, (string) $ready['assignment_id'], (string) $ready['user_id'], 'concurrent-a']);
        $second = $this->startPhpScript($worker, [$database, (string) $ready['assignment_id'], (string) $ready['user_id'], 'concurrent-b']);
        $outA = $this->finishPhpScript($first);
        $outB = $this->finishPhpScript($second);

        $count = (int) (new \PDO('sqlite:'.$database))->query("select count(*) from payment_intents")->fetchColumn();
        $open = (int) (new \PDO('sqlite:'.$database))->query("select count(*) from payment_intents where status = 'open'")->fetchColumn();
        if (is_file($database)) {
            unlink($database);
        }

        $combined = $outA."\n".$outB;
        $successes = substr_count($outA."\n".$outB, '"ok":true');
        $controlled = str_contains($combined, 'already has an open checkout')
            || str_contains($combined, 'database is locked');

        $this->assertSame(1, $count, $combined);
        $this->assertSame(1, $open, $combined);
        $this->assertSame(1, $successes, $combined);
        $this->assertTrue($controlled, $combined);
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

    public function test_a_locked_database_returns_a_retryable_response(): void
    {
        $request = \Illuminate\Http\Request::create('/api/v1/assignments/1/checkout', 'POST');
        $request->headers->set('Accept', 'application/json');
        $exception = new QueryException('sqlite', 'insert into payment_intents', [], new \Exception('database is locked'));
        $response = app(\Illuminate\Contracts\Debug\ExceptionHandler::class)->render($request, $exception);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertTrue($response->getData(true)['retryable']);
        $this->assertSame('The payment database is busy. Retry the request.', $response->getData(true)['message']);
    }

    public function test_a_lost_dispute_does_not_refund_the_payment(): void
    {
        [$studio, $assignment] = $this->readyAssignment('dispute-lost');
        $finance = $this->financeAdmin();
        $payment = $this->capture($studio, $assignment, 'lost-1');
        $dispute = app(DisputeService::class)->open($payment, $studio);
        app(DisputeService::class)->resolve($dispute, $finance, 'lost');

        $payment = $payment->fresh();
        $this->assertSame('resolved', $dispute->fresh()->status);
        $this->assertSame('lost', $dispute->fresh()->outcome);
        $this->assertSame('disputed', $payment->status->value);
        $this->assertSame(0, $payment->refunded_paise);
        $this->assertSame(0, Refund::query()->where('payment_id', $payment->id)->count());
        $this->assertSame('held', $payment->transfer->fresh()->status->value);
        $this->assertSame(0, LedgerPosting::query()->where('payment_id', $payment->id)->where('event_type', 'refund')->count());
    }

    public function test_a_refund_is_a_separate_operation_and_is_idempotent(): void
    {
        [$studio, $assignment] = $this->readyAssignment('refund-twice');
        $payment = $this->capture($studio, $assignment, 'refund-twice');
        $first = app(RefundService::class)->simulate($payment, $studio, 20000, 'same-refund');
        $second = app(RefundService::class)->simulate($payment->fresh(), $studio, 20000, 'same-refund');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Refund::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(20000, $payment->fresh()->refunded_paise);
        $this->assertSame('partially_refunded', $payment->fresh()->status->value);
        $this->assertSame(1, $payment->transfer->fresh()->reversals()->count());
    }

    public function test_release_is_blocked_while_a_dispute_is_unresolved(): void
    {
        config(['payments.release_rule' => 'simulated-test-rule']);
        [$studio, $assignment] = $this->readyAssignment('release-dispute');
        $finance = $this->financeAdmin();
        $payment = $this->capture($studio, $assignment, 'release-dispute');
        app(DisputeService::class)->open($payment, $studio);

        try {
            app(TransferService::class)->release($payment->transfer->fresh(), $finance);
            $this->fail('A disputed payment must not release a hold.');
        } catch (ConflictException $exception) {
            $this->assertStringContainsString('disputed', $exception->getMessage());
        }

        $this->assertSame('held', $payment->transfer->fresh()->status->value);
        $this->assertTrue(PaymentAuditLog::query()->where('action', 'release_blocked')->exists());
    }

    public function test_stale_received_webhooks_are_recovered_after_the_delay(): void
    {
        [$studio, $assignment] = $this->readyAssignment('recover-hook');
        $intent = app(CheckoutService::class)->start($assignment, $studio, 'recover-1');
        app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');
        $body = json_encode(['order_reference' => $intent->provider_order_reference, 'delay_seconds' => 120], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $body, 'test-simulated-webhook-secret');
        app(WebhookService::class)->receive('fake', $body, $signature, 'evt-recover', 'payment.captured');
        $event = WebhookEvent::query()->where('event_id', 'evt-recover')->first();
        $event->update(['available_at' => now()->subSecond()]);

        $recovered = app(WebhookService::class)->retryFailed();

        $this->assertSame(1, $recovered);
        $this->assertSame('processed', $event->fresh()->status);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_duplicate_capture_postings_and_direct_ledger_updates_are_rejected(): void
    {
        [$studio, $assignment] = $this->readyAssignment('ledger-unique');
        $payment = $this->capture($studio, $assignment, 'ledger-unique');

        try {
            app(LedgerService::class)->postCapture($payment);
            $this->fail('A second capture posting must be rejected.');
        } catch (ConflictException $exception) {
            $this->assertStringContainsString('already exists', $exception->getMessage());
        }

        $posting = LedgerPosting::query()->where('payment_id', $payment->id)->where('event_type', 'capture')->first();

        try {
            DB::table('ledger_postings')->where('id', $posting->id)->update(['reason' => 'sql-changed']);
            $this->fail('A direct SQL update must not change a ledger posting.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('cannot be changed', $exception->getMessage());
        }

        $this->assertNull($posting->fresh()->reason);
        $this->assertSame(1, LedgerPosting::query()->where('payment_id', $payment->id)->where('event_type', 'capture')->count());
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
