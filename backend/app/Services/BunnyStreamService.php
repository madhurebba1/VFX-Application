<?php

namespace App\Services;

use App\Enums\OrganizationType;
use App\Enums\UserStatus;
use App\Exceptions\IntegrationUnavailableException;
use App\Models\ProviderProfile;
use App\Models\StudioProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class BunnyStreamService
{
    public function configured(): bool
    {
        return filled(config('marketplace.bunny.api_key'))
            && filled(config('marketplace.bunny.library_id'))
            && filled(config('marketplace.bunny.token_key'));
    }

    /**
     * @return array{video_id: string, expires: int, token: string, embed_url: string}
     */
    public function authorizePlayback(User $user, string $videoId): array
    {
        if (! $this->configured()) {
            throw new IntegrationUnavailableException(
                'Bunny Stream is not configured. Set BUNNY_STREAM_API_KEY, BUNNY_STREAM_LIBRARY_ID, and BUNNY_STREAM_TOKEN_KEY.'
            );
        }

        $providers = ProviderProfile::query()->with('user')->where('showreel_video_id', $videoId)->get();
        $studios = StudioProfile::query()->with('organization')->where('showreel_video_id', $videoId)->get();

        if ($providers->isEmpty() && $studios->isEmpty()) {
            abort(404, 'This showreel is not available.');
        }

        if (! $this->canWatch($user, $providers, $studios)) {
            abort(403, 'You cannot play this showreel.');
        }

        $expires = now()->addHour()->getTimestamp();
        $token = hash('sha256', (string) config('marketplace.bunny.token_key').$videoId.$expires);
        $library = (string) config('marketplace.bunny.library_id');

        return [
            'video_id' => $videoId,
            'expires' => $expires,
            'token' => $token,
            'embed_url' => "https://iframe.mediadelivery.net/embed/{$library}/{$videoId}?token={$token}&expires={$expires}",
        ];
    }

    /**
     * @param  Collection<int, ProviderProfile>  $providers
     * @param  Collection<int, StudioProfile>  $studios
     */
    private function canWatch(User $user, Collection $providers, Collection $studios): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        foreach ($providers as $profile) {
            if ($profile->user_id === $user->id || $this->providerShowreelIsPublic($profile)) {
                return true;
            }
        }

        foreach ($studios as $profile) {
            if ($user->managesOrganization($profile->organization) || $this->studioShowreelIsPublic($profile)) {
                return true;
            }
        }

        return false;
    }

    private function providerShowreelIsPublic(ProviderProfile $profile): bool
    {
        $owner = $profile->user;

        return $owner !== null
            && $owner->status === UserStatus::Active
            && $owner->can_provide_services;
    }

    private function studioShowreelIsPublic(StudioProfile $profile): bool
    {
        $organization = $profile->organization;

        return $organization !== null
            && $organization->type === OrganizationType::VfxStudio;
    }
}
