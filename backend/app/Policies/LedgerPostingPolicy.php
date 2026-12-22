<?php

namespace App\Policies;

use App\Models\LedgerPosting;
use App\Models\User;

class LedgerPostingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isFinanceAdmin();
    }

    public function view(User $user, LedgerPosting $posting): bool
    {
        return $user->isFinanceAdmin();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, LedgerPosting $posting): bool
    {
        return false;
    }

    public function delete(User $user, LedgerPosting $posting): bool
    {
        return false;
    }
}
