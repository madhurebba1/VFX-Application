<?php

namespace App\Policies;

use App\Models\MediaAsset;
use App\Models\User;

class MediaAssetPolicy
{
    public function view(?User $user, MediaAsset $media): bool
    {
        if ($media->isPubliclyVisible()) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $user->isAdmin() || $media->owner_user_id === $user->id;
    }

    public function update(User $user, MediaAsset $media): bool
    {
        return $media->owner_user_id === $user->id && ! $user->isAdmin();
    }

    public function delete(User $user, MediaAsset $media): bool
    {
        return $media->owner_user_id === $user->id || $user->isAdmin();
    }

    public function review(User $user, MediaAsset $media): bool
    {
        return $user->isAdmin();
    }

    public function preview(User $user, MediaAsset $media): bool
    {
        return $user->isAdmin() || $media->owner_user_id === $user->id;
    }
}
