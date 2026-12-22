<?php

namespace App\Models;

use App\Enums\PaymentIntentStatus;
use App\Enums\PayeeType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PaymentIntent extends Model
{
    protected $fillable = [
        'reference',
        'idempotency_key',
        'assignment_id',
        'seller_account_id',
        'commission_rule_id',
        'commission_rule_version',
        'payer_user_id',
        'payer_organization_id',
        'payee_user_id',
        'payee_organization_id',
        'payee_type',
        'amount_paise',
        'commission_paise',
        'seller_payable_paise',
        'currency',
        'snapshot_version',
        'assignment_snapshot',
        'status',
        'provider',
        'provider_order_reference',
        'label',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => PaymentIntentStatus::class,
            'payee_type' => PayeeType::class,
            'amount_paise' => 'integer',
            'commission_paise' => 'integer',
            'seller_payable_paise' => 'integer',
            'snapshot_version' => 'integer',
            'commission_rule_version' => 'integer',
            'assignment_snapshot' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function sellerAccount(): BelongsTo
    {
        return $this->belongsTo(SellerAccount::class);
    }

    public function commissionRule(): BelongsTo
    {
        return $this->belongsTo(CommissionRule::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }
}
