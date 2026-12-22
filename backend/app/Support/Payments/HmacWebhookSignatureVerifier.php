<?php

namespace App\Support\Payments;

use App\Contracts\WebhookSignatureVerifier;

class HmacWebhookSignatureVerifier implements WebhookSignatureVerifier
{
    public function __construct(private readonly ?string $secret) {}

    public function verify(string $rawBody, ?string $signature): bool
    {
        if ($this->secret === null || $this->secret === '' || $signature === null || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $this->secret);

        return hash_equals($expected, $signature);
    }
}
