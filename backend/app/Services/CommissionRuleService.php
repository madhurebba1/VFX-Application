<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Models\CommissionRule;
use App\Models\User;
use App\Support\Payments\PaymentAdapterGuard;

class CommissionRuleService
{
    public function activate(User $actor, int $version, ?int $rateBps): CommissionRule
    {
        PaymentAdapterGuard::assertUsable();

        if (! $actor->isFinanceAdmin()) {
            throw new ConflictException('Only a finance administrator can record a commission rule.');
        }

        if (CommissionRule::query()->where('version', $version)->exists()) {
            throw new ConflictException('That commission rule version already exists.');
        }

        CommissionRule::query()->where('active', true)->update([
            'active' => false,
            'effective_to' => now(),
        ]);

        return CommissionRule::query()->create([
            'version' => $version,
            'currency' => 'INR',
            'basis' => 'percentage_of_agreed_amount',
            'rate_bps' => $rateBps,
            'effective_from' => now(),
            'active' => true,
            'created_by' => $actor->id,
        ]);
    }

    public function current(): ?CommissionRule
    {
        return CommissionRule::query()->where('active', true)->orderByDesc('version')->first();
    }
}
