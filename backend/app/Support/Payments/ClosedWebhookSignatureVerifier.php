<?php

namespace App\Support\Payments;

use App\Contracts\WebhookSignatureVerifier;

class ClosedWebhookSignatureVerifier implements WebhookSignatureVerifier
{
    public function verify(string $rawBody, ?string $signature): bool
    {
        return false;
    }
}
