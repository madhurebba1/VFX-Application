<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('marketplace:check-database', function () {
    $name = (string) config('database.default');
    $this->line('connection='.$name);

    $row = \Illuminate\Support\Facades\DB::select('select 1 as ok');
    $this->line('select='.$row[0]->ok);

    if ($name !== 'mysql') {
        $this->warn('The active connection is not MySQL. This check did not open or modify a MySQL database.');

        return 0;
    }

    $version = \Illuminate\Support\Facades\DB::select('select version() as version');
    $this->line('mysql='.$version[0]->version);

    return 0;
})->purpose('Read the configured database without migrating or writing');

Artisan::command('payments:recover-webhooks', function () {
    $count = app(\App\Services\WebhookService::class)->retryFailed();
    $this->line('recovered='.$count);

    return 0;
})->purpose('Retry failed payment webhooks and received events whose delay has passed');

Schedule::command('payments:recover-webhooks')->everyMinute();
