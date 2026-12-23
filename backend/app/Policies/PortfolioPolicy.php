<?php

namespace App\Policies;

use App\Models\Portfolio;
use App\Models\User;

class PortfolioPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can_provide_services || $user->can_hire;
    }

    public function view(?User $user, Portfolio $portfolio): bool
    {
        if ($portfolio->is_published) {
            return true;
        }

        return $user !== null && $this->manage($user, $portfolio);
    }

    public function manage(User $user, Portfolio $portfolio): bool
    {
        if ($portfolio->user_id !== null) {
            return $user->id === $portfolio->user_id;
        }

        return $user->managesOrganization($portfolio->organization);
    }

    public function update(User $user, Portfolio $portfolio): bool
    {
        return $this->manage($user, $portfolio);
    }

    public function delete(User $user, Portfolio $portfolio): bool
    {
        return $this->manage($user, $portfolio);
    }
}
