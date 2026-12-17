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
            'data' => new UserResource($request->user()->load(['providerProfile', 'organizations.studioProfile'])),
            'message' => null,
        ]);
    }

    public function updateMe(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->fill($request->validated());
        $user->save();

        return response()->json([
            'data' => new UserResource($user->refresh()->load(['providerProfile', 'organizations'])),
            'message' => 'Profile updated.',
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
