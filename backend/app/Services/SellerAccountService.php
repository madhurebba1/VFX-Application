<?php

namespace App\Services;

use App\Enums\PayeeType;
use App\Enums\SellerType;
use App\Exceptions\ConflictException;
use App\Models\Organization;
use App\Models\PaymentAuditLog;
use App\Models\SellerAccount;
use App\Models\User;
use App\Support\Payments\PaymentAdapterGuard;
use Illuminate\Support\Str;

class SellerAccountService
{
    public function startFreelancer(User $user): SellerAccount
    {
        if (! $user->can_provide_services || ! $user->hasVerifiedEmail()) {
            throw new ConflictException('This account cannot start seller onboarding.');
        }

        return $this->create(SellerType::Freelancer, $user->id, null, $user);
    }

    public function startTeam(User $actor, Organization $organization): SellerAccount
    {
        if (! $actor->managesOrganization($organization)) {
            throw new ConflictException('You cannot start seller onboarding for this team.');
        }

        return $this->create(SellerType::Team, null, $organization->id, $actor);
    }

    public function applySimulatedVerification(SellerAccount $account, User $actor, string $status): SellerAccount
    {
        if (! $actor->isFinanceAdmin()) {
            throw new ConflictException('Only a finance administrator can record a simulated seller result.');
        }

        PaymentAdapterGuard::assertUsable();

        if (config('payments.provider') !== 'fake') {
            throw new ConflictException('Seller verification is not connected to a payment provider.');
        }

        $allowed = ['submitted', 'under_review', 'active', 'rejected', 'suspended'];

        if (! in_array($status, $allowed, true)) {
            throw new ConflictException('That seller status is not recognized.');
        }

        $from = $account->verification_status;
        $account->update([
            'onboarding_status' => $status,
            'verification_status' => $status,
            'provider_account_reference' => $account->provider_account_reference ?: 'SIM-SELLER-'.$account->reference,
        ]);

        $this->audit($actor, $account, 'seller_verification', $from, $status);

        return $account->refresh();
    }

    public function forPayee(PayeeType $type, int $userId, ?int $organizationId): ?SellerAccount
    {
        $query = SellerAccount::query()->where('provider', 'fake')->where('seller_type', $type->value);

        if ($type === PayeeType::Freelancer) {
            return $query->where('user_id', $userId)->whereNull('organization_id')->first();
        }

        return $query->where('organization_id', $organizationId)->whereNull('user_id')->first();
    }

    private function create(SellerType $type, ?int $userId, ?int $organizationId, User $actor): SellerAccount
    {
        PaymentAdapterGuard::assertUsable();

        $existing = SellerAccount::query()
            ->where('provider', 'fake')
            ->where('seller_type', $type->value)
            ->when($userId, fn ($query) => $query->where('user_id', $userId))
            ->when($organizationId, fn ($query) => $query->where('organization_id', $organizationId))
            ->first();

        if ($existing) {
            return $existing;
        }

        $account = SellerAccount::query()->create([
            'reference' => 'SIM-SELLER-'.Str::upper((string) Str::ulid()),
            'seller_type' => $type,
            'user_id' => $userId,
            'organization_id' => $organizationId,
            'provider' => 'fake',
            'provider_account_reference' => null,
            'onboarding_status' => 'submitted',
            'verification_status' => 'submitted',
            'label' => 'SIMULATED',
        ]);

        $this->audit($actor, $account, 'seller_started', null, 'submitted');

        return $account;
    }

    private function audit(User $actor, SellerAccount $account, string $action, ?string $from, string $to): void
    {
        PaymentAuditLog::query()->create([
            'actor_user_id' => $actor->id,
            'subject_type' => SellerAccount::class,
            'subject_id' => $account->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'source' => 'api',
        ]);
    }
}
