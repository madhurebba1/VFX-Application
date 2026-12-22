<?php

namespace App\Policies;

use App\Models\SellerAccount;
use App\Models\User;

class SellerAccountPolicy
{
    public function view(User $user, SellerAccount $account): bool
    {
        return $user->isFinanceAdmin()
            || $user->id === $account->user_id
            || $user->managesOrganization($account->organization);
    }

    public function update(User $user, SellerAccount $account): bool
    {
        return false;
    }
}
