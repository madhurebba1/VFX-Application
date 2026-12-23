<?php

namespace App\Policies;

use App\Enums\AccountType;
use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Organization $organization): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->status === UserStatus::Active && in_array($user->account_type, [
            AccountType::IndependentTeam,
            AccountType::VfxStudio,
            AccountType::ProductionCompany,
            AccountType::Admin,
        ], true);
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->managesOrganization($organization);
    }

    public function invite(User $user, Organization $organization): bool
    {
        return $user->managesOrganization($organization);
    }

    public function manageMembers(User $user, Organization $organization): bool
    {
        return $user->managesOrganization($organization);
    }
}
