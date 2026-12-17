<?php

namespace App\Policies;

use App\Models\Assignment;
use App\Models\User;

class AssignmentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Assignment $assignment): bool
    {
        return $user->isAdmin()
            || $user->id === $assignment->assignee_user_id
            || $user->managesProject($assignment->project);
    }

    public function update(User $user, Assignment $assignment): bool
    {
        return $user->managesProject($assignment->project);
    }

    public function deliver(User $user, Assignment $assignment): bool
    {
        return $user->id === $assignment->assignee_user_id || $user->isAdmin();
    }
}
