<?php

namespace App\Support\Payments;

use App\Exceptions\IntegrationUnavailableException;

final class PaymentAdapterGuard
{
    public static function assertUsable(): void
    {
        $provider = config('payments.provider');

        if (! is_string($provider) || $provider === '') {
            throw new IntegrationUnavailableException('A payment provider must be configured explicitly.');
        }

        if ($provider === 'fake') {
            if (app()->environment('production')) {
                throw new IntegrationUnavailableException('The simulated payment adapter cannot run in production.');
            }

            if (! app()->environment(['local', 'testing'])) {
                throw new IntegrationUnavailableException('The simulated payment adapter requires an explicit local or testing environment.');
            }

            return;
        }

        throw new IntegrationUnavailableException('No live payment adapter is configured.');
    }

    public static function fakeAllowed(): bool
    {
        return config('payments.provider') === 'fake'
            && app()->environment(['local', 'testing']);
    }
}
