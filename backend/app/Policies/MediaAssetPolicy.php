<?php

namespace App\Policies;

use App\Models\MediaAsset;
use App\Models\User;

class MediaAssetPolicy
{
    public function download(User $user, MediaAsset $asset): bool
    {
        return $user->isAdmin() || $user->id === $asset->owner_user_id;
    }
}
