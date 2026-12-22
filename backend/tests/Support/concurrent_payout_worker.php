<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\PayoutService;
use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__, 2);
$database = $argv[1] ?? '';
$transferId = (int) ($argv[2] ?? 0);
$financeId = (int) ($argv[3] ?? 0);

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

try {
    $payout = app(PayoutService::class)->settle(
        User::query()->findOrFail($financeId),
        [$transferId],
    );
    echo json_encode(['ok' => true, 'payout_id' => $payout->id, 'amount_paise' => $payout->amount_paise]), PHP_EOL;
} catch (Throwable $exception) {
    echo json_encode(['ok' => false, 'error' => $exception->getMessage()]), PHP_EOL;
}
