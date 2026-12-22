<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransferReversal extends Model
{
    protected $fillable = [
        'reference',
        'seller_transfer_id',
        'refund_id',
        'amount_paise',
        'currency',
        'status',
        'provider_reversal_reference',
        'label',
    ];

    protected function casts(): array
    {
        return [
            'amount_paise' => 'integer',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(SellerTransfer::class, 'seller_transfer_id');
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }
}
