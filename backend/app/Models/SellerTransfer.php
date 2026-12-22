<?php

namespace App\Models;

use App\Enums\TransferStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SellerTransfer extends Model
{
    protected $fillable = [
        'reference',
        'payment_id',
        'seller_account_id',
        'amount_paise',
        'original_amount_paise',
        'currency',
        'status',
        'released_at',
        'failure_reason',
        'label',
    ];

    protected function casts(): array
    {
        return [
            'status' => TransferStatus::class,
            'amount_paise' => 'integer',
            'original_amount_paise' => 'integer',
            'released_at' => 'datetime',
        ];
    }

    public function originalAmountPaise(): int
    {
        if ($this->original_amount_paise !== null) {
            return (int) $this->original_amount_paise;
        }

        return (int) ($this->payment?->seller_payable_paise ?? $this->amount_paise);
    }

    public function reversedAmountPaise(): int
    {
        return (int) $this->reversals()->sum('amount_paise');
    }

    public function remainingReversiblePaise(): int
    {
        return max(0, $this->originalAmountPaise() - $this->reversedAmountPaise());
    }

    public function wasReleased(): bool
    {
        return $this->released_at !== null || $this->status === TransferStatus::Released;
    }

    public function isPayoutEligible(): bool
    {
        if ($this->payoutItem !== null || $this->remainingReversiblePaise() < 1) {
            return false;
        }

        if ((int) $this->amount_paise !== $this->remainingReversiblePaise()) {
            return false;
        }

        if ($this->status === TransferStatus::Released) {
            return true;
        }

        return $this->status === TransferStatus::PartiallyReversed && $this->wasReleased();
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function sellerAccount(): BelongsTo
    {
        return $this->belongsTo(SellerAccount::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TransferAttempt::class);
    }

    public function payoutItem(): HasOne
    {
        return $this->hasOne(PayoutItem::class);
    }

    public function reversals(): HasMany
    {
        return $this->hasMany(TransferReversal::class);
    }
}
