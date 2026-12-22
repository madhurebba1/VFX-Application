<?php

namespace App\Contracts;

interface WebhookSignatureVerifier
{
    public function verify(string $rawBody, ?string $signature): bool;
}
