<?php

namespace App\Policies;

use App\Models\Deliverable;
use App\Models\User;

class DeliverablePolicy
{
    public function view(User $user, Deliverable $deliverable): bool
    {
        $assignment = $deliverable->assignment;

        return $user->can('view', $assignment);
    }

    public function review(User $user, Deliverable $deliverable): bool
    {
        return $user->managesProject($deliverable->assignment->project);
    }
}
