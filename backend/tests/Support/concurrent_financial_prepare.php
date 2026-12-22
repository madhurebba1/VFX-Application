<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Services\AssignmentService;
use App\Services\CheckoutService;
use App\Services\CommissionRuleService;
use App\Services\PaymentStateService;
use App\Services\SellerAccountService;
use App\Services\TransferService;
use App\Support\Payments\FakePaymentGateway;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

$root = dirname(__DIR__, 2);
$database = $argv[1] ?? '';
$release = ($argv[2] ?? '') === 'release';

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';
putenv('DB_CONNECTION=sqlite');
$_ENV['DB_CONNECTION'] = 'sqlite';
$_SERVER['DB_CONNECTION'] = 'sqlite';
putenv('DB_DATABASE='.$database);
$_ENV['DB_DATABASE'] = $database;
$_SERVER['DB_DATABASE'] = $database;
putenv('PAYMENT_PROVIDER=fake');
$_ENV['PAYMENT_PROVIDER'] = 'fake';
$_SERVER['PAYMENT_PROVIDER'] = 'fake';
putenv('PAYMENT_WEBHOOK_SECRET=test-simulated-webhook-secret');
$_ENV['PAYMENT_WEBHOOK_SECRET'] = 'test-simulated-webhook-secret';
putenv('PAYMENT_RELEASE_RULE=simulated-test-rule');
$_ENV['PAYMENT_RELEASE_RULE'] = 'simulated-test-rule';
putenv('CACHE_STORE=array');
$_ENV['CACHE_STORE'] = 'array';

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['payments.release_rule' => 'simulated-test-rule']);
Artisan::call('migrate:fresh', ['--force' => true]);

$category = Category::query()->create([
    'name' => 'FX Simulation',
    'slug' => 'fx-simulation',
    'description' => 'Fire, water, and destruction.',
    'sort_order' => 1,
]);
$studio = User::factory()->studio()->create();
$provider = User::factory()->create();
$project = Project::query()->create([
    'owner_user_id' => $studio->id,
    'category_id' => $category->id,
    'title' => 'Concurrent Refund Shot',
    'slug' => 'concurrent-refund-shot',
    'summary' => 'A sequence used to prove concurrent refunds.',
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
$finance = User::factory()->admin()->create();
$finance->forceFill(['finance_admin' => true])->save();
$seller = app(SellerAccountService::class)->startFreelancer($provider);
app(SellerAccountService::class)->applySimulatedVerification($seller, $finance, 'active');
app(CommissionRuleService::class)->activate($finance, 1, 1000);

$intent = app(CheckoutService::class)->start($assignment->fresh(['project', 'proposal']), $studio, 'concurrent-capture');
app(FakePaymentGateway::class)->simulatePayment($intent->provider_order_reference, 'captured');
$payment = app(PaymentStateService::class)->confirm($intent->fresh(), $studio)->payment;

if ($release) {
    app(TransferService::class)->release($payment->transfer, $finance);
}

echo json_encode([
    'assignment_id' => $assignment->id,
    'payment_id' => $payment->id,
    'transfer_id' => $payment->transfer->id,
    'studio_id' => $studio->id,
    'finance_id' => $finance->id,
    'database' => config('database.connections.sqlite.database'),
]), PHP_EOL;
