<?php

declare(strict_types=1);

use App\Models\Payment;
use App\Models\User;
use App\Services\RefundService;
use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__, 2);
$database = $argv[1] ?? '';
$paymentId = (int) ($argv[2] ?? 0);
$userId = (int) ($argv[3] ?? 0);
$amount = (int) ($argv[4] ?? 0);
$key = (string) ($argv[5] ?? '');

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
putenv('CACHE_STORE=array');
$_ENV['CACHE_STORE'] = 'array';

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $refund = app(RefundService::class)->simulate(
        Payment::query()->findOrFail($paymentId),
        User::query()->findOrFail($userId),
        $amount,
        $key,
    );
    echo json_encode(['ok' => true, 'refund_id' => $refund->id, 'key' => $key]), PHP_EOL;
} catch (Throwable $exception) {
    echo json_encode(['ok' => false, 'error' => $exception->getMessage(), 'key' => $key]), PHP_EOL;
}
