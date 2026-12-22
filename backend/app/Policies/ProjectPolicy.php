<?php

namespace App\Policies;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Project $project): bool
    {
        if ($project->status->isPublic()) {
            return true;
        }

        return $user !== null && ($user->isAdmin() || $user->managesProject($project));
    }

    public function create(User $user): bool
    {
        return $user->can_hire;
    }

    public function update(User $user, Project $project): bool
    {
        return $user->managesProject($project);
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->managesProject($project) && $project->status === ProjectStatus::Draft;
    }

    public function downloadFiles(User $user, Project $project): bool
    {
        if ($user->managesProject($project)) {
            return true;
        }

        return $project->assignments()->where('assignee_user_id', $user->id)->exists();
    }
}
