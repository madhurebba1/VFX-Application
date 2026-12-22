<?php

namespace App\Policies;

use App\Models\PaymentIntent;
use App\Models\User;

class PaymentIntentPolicy
{
    public function view(User $user, PaymentIntent $intent): bool
    {
        if ($user->isFinanceAdmin()) {
            return true;
        }

        if ($user->isAdmin()) {
            return false;
        }

        return $user->can('view', $intent->assignment);
    }

    public function confirm(User $user, PaymentIntent $intent): bool
    {
        return $user->managesProject($intent->assignment->project) || $user->isFinanceAdmin();
    }

    public function update(User $user, PaymentIntent $intent): bool
    {
        return false;
    }
}
