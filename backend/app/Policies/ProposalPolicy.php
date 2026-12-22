<?php

namespace App\Policies;

use App\Enums\ProjectStatus;
use App\Enums\UserStatus;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;

class ProposalPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Proposal $proposal): bool
    {
        return $user->isAdmin()
            || $user->id === $proposal->user_id
            || $user->managesProject($proposal->project);
    }

    public function create(User $user, Project $project): bool
    {
        return $user->can_provide_services
            && $user->status === UserStatus::Active
            && $project->status === ProjectStatus::Open
            && $user->id !== $project->owner_user_id;
    }

    public function updateStatus(User $user, Proposal $proposal): bool
    {
        return $user->id === $proposal->user_id
            || $user->managesProject($proposal->project);
    }

    public function accept(User $user, Proposal $proposal): bool
    {
        return $user->id !== $proposal->user_id
            && $user->managesProject($proposal->project);
    }
}
