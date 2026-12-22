<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function view(User $user, Payment $payment): bool
    {
        if ($user->isFinanceAdmin()) {
            return true;
        }

        if ($user->isAdmin()) {
            return false;
        }

        return $user->can('view', $payment->assignment);
    }

    public function checkout(User $user, Payment $payment): bool
    {
        return false;
    }

    public function update(User $user, Payment $payment): bool
    {
        return false;
    }

    public function delete(User $user, Payment $payment): bool
    {
        return false;
    }
}
