<?php

namespace App\Models;

use App\Enums\TransferAttemptStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransferAttempt extends Model
{
    protected $fillable = [
        'seller_transfer_id',
        'attempt_number',
        'status',
        'provider_transfer_reference',
        'provider_response_reference',
        'failure_reason',
        'submitted_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => TransferAttemptStatus::class,
            'attempt_number' => 'integer',
            'submitted_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(SellerTransfer::class, 'seller_transfer_id');
    }
}
