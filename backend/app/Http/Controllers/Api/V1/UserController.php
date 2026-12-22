<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => new UserResource($request->user()->load(['providerProfile', 'organizations.studioProfile', 'mediaAssets'])),
            'message' => null,
        ]);
    }

    public function updateMe(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->safe()->only(['name', 'title', 'location']);
        $emailChanged = $request->filled('email') && $request->string('email')->toString() !== $user->email;

        if ($emailChanged) {
            $data['email'] = $request->string('email')->toString();
            $data['email_verified_at'] = null;
        }

        $user->forceFill($data);
        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json([
            'data' => new UserResource($user->refresh()->load(['providerProfile', 'organizations', 'mediaAssets'])),
            'message' => $emailChanged ? 'Profile updated. Verify the new email address.' : 'Profile updated.',
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();
        $user->forceFill(['password' => $data['password']])->save();

        $currentToken = $user->currentAccessToken();
        $currentTokenId = $currentToken instanceof \Laravel\Sanctum\PersonalAccessToken
            ? $currentToken->getKey()
            : null;

        $user->tokens()
            ->when($currentTokenId, fn ($tokens) => $tokens->whereKeyNot($currentTokenId))
            ->delete();

        return response()->json([
            'data' => null,
            'message' => 'Password updated.',
        ]);
    }

    public function show(Request $request, User $user): JsonResponse
    {
        $viewer = $request->user();
        if ($viewer->id !== $user->id && ! $viewer->isAdmin()) {
            abort(403);
        }

        return response()->json([
            'data' => new UserResource($user->load(['providerProfile', 'organizations'])),
            'message' => null,
        ]);
    }
}
