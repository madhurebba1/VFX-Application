<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Refund extends Model
{
    protected $fillable = [
        'reference',
        'idempotency_key',
        'payment_id',
        'amount_paise',
        'currency',
        'status',
        'provider_refund_reference',
        'failure_reason',
        'label',
        'requested_by',
    ];

    protected function casts(): array
    {
        return [
            'amount_paise' => 'integer',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(TransferReversal::class);
    }
}
