<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\PayeeType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    protected $fillable = [
        'reference',
        'payment_intent_id',
        'assignment_id',
        'payer_user_id',
        'payee_user_id',
        'payee_organization_id',
        'payee_type',
        'amount_paise',
        'commission_paise',
        'seller_payable_paise',
        'refunded_paise',
        'currency',
        'status',
        'provider',
        'provider_payment_reference',
        'provider_fee_paise',
        'provider_tax_paise',
        'assignment_snapshot',
        'label',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'payee_type' => PayeeType::class,
            'amount_paise' => 'integer',
            'commission_paise' => 'integer',
            'seller_payable_paise' => 'integer',
            'refunded_paise' => 'integer',
            'provider_fee_paise' => 'integer',
            'provider_tax_paise' => 'integer',
            'assignment_snapshot' => 'array',
            'captured_at' => 'datetime',
        ];
    }

    public function intent(): BelongsTo
    {
        return $this->belongsTo(PaymentIntent::class, 'payment_intent_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function transfer(): HasOne
    {
        return $this->hasOne(SellerTransfer::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }
}
