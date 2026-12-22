<?php

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Contracts\WebhookSignatureVerifier;
use App\Models\User;
use App\Support\Payments\ClosedWebhookSignatureVerifier;
use App\Support\Payments\FakePaymentGateway;
use App\Support\Payments\HmacWebhookSignatureVerifier;
use App\Support\Payments\PaymentAdapterGuard;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentGateway::class, function () {
            PaymentAdapterGuard::assertUsable();

            return new FakePaymentGateway;
        });

        $this->app->singleton(WebhookSignatureVerifier::class, function () {
            $secret = config('payments.webhook_secret');

            if (! is_string($secret) || $secret === '') {
                return new ClosedWebhookSignatureVerifier;
            }

            return new HmacWebhookSignatureVerifier($secret);
        });
    }

    public function boot(): void
    {
        if (app()->environment('production') && config('payments.provider') === 'fake') {
            throw new \RuntimeException('The simulated payment adapter cannot run in production.');
        }

        Gate::define('finance-admin', fn (User $user): bool => $user->isFinanceAdmin());

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        ResetPassword::createUrlUsing(function (User $user, string $token) {
            return rtrim((string) config('app.frontend_url'), '/')
                .'/forgot-password?token='.$token.'&email='.urlencode($user->email);
        });
    }
}
