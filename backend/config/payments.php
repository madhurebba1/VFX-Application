<?php

return [
    'provider' => env('PAYMENT_PROVIDER'),
    'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET'),
    'fee_bearer' => env('PAYMENT_FEE_BEARER'),
    'release_rule' => env('PAYMENT_RELEASE_RULE'),
    'label' => 'SIMULATED',
];
