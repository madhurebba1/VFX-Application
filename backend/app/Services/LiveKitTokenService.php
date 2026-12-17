<?php

namespace App\Services;

use App\Exceptions\IntegrationUnavailableException;
use App\Models\Assignment;
use App\Models\Conversation;
use App\Models\User;

class LiveKitTokenService
{
    public function configured(): bool
    {
        return filled(config('marketplace.livekit.api_key'))
            && filled(config('marketplace.livekit.api_secret'))
            && filled(config('marketplace.livekit.url'));
    }

    /**
     * @return array{url: string, token: string, room: string}
     */
    public function issue(User $user, string $room, ?Assignment $assignment = null, ?Conversation $conversation = null): array
    {
        if (! $this->configured()) {
            throw new IntegrationUnavailableException(
                'LiveKit is not configured. Set LIVEKIT_URL, LIVEKIT_API_KEY, and LIVEKIT_API_SECRET.'
            );
        }

        $allowed = $user->isAdmin();
        if ($assignment) {
            $allowed = $allowed
                || $assignment->assignee_user_id === $user->id
                || $user->managesProject($assignment->project);
        }
        if ($conversation) {
            $allowed = $allowed || $conversation->users()->whereKey($user->id)->exists();
        }
        if ($assignment === null && $conversation === null) {
            $allowed = false;
        }

        if (! $allowed) {
            abort(403, 'You cannot join this room.');
        }

        $now = now()->timestamp;
        $payload = [
            'iss' => config('marketplace.livekit.api_key'),
            'sub' => (string) $user->id,
            'name' => $user->name,
            'nbf' => $now,
            'exp' => $now + 7200,
            'video' => [
                'roomJoin' => true,
                'room' => $room,
                'canPublish' => true,
                'canSubscribe' => true,
            ],
        ];

        return [
            'url' => (string) config('marketplace.livekit.url'),
            'room' => $room,
            'token' => $this->encode($payload, (string) config('marketplace.livekit.api_secret')),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encode(array $payload, string $secret): string
    {
        $header = $this->base64(['alg' => 'HS256', 'typ' => 'JWT']);
        $body = $this->base64($payload);
        $signature = $this->base64(hash_hmac('sha256', $header.'.'.$body, $secret, true), raw: true);

        return $header.'.'.$body.'.'.$signature;
    }

    private function base64(mixed $value, bool $raw = false): string
    {
        $encoded = $raw ? $value : json_encode($value, JSON_THROW_ON_ERROR);

        return rtrim(strtr(base64_encode($encoded), '+/', '-_'), '=');
    }
}
