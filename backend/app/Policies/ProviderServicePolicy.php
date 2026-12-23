<?php

namespace App\Policies;

use App\Models\ProviderService;
use App\Models\User;

class ProviderServicePolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->can_provide_services;
    }

    public function update(User $user, ProviderService $listing): bool
    {
        return $user->id === $listing->user_id && $user->can_provide_services;
    }

    public function delete(User $user, ProviderService $listing): bool
    {
        return $this->update($user, $listing);
    }
}
