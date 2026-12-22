<?php

namespace App\Models;

use App\Enums\SellerType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SellerAccount extends Model
{
    protected $fillable = [
        'reference',
        'seller_type',
        'user_id',
        'organization_id',
        'provider',
        'provider_account_reference',
        'onboarding_status',
        'verification_status',
        'label',
    ];

    protected function casts(): array
    {
        return [
            'seller_type' => SellerType::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function paymentIntents(): HasMany
    {
        return $this->hasMany(PaymentIntent::class);
    }

    public function isActive(): bool
    {
        return $this->verification_status === 'active' && $this->onboarding_status === 'active';
    }
}
