<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProviderProfileRequest;
use App\Http\Resources\Api\V1\ProviderProfileResource;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Support\Money;
use App\Support\Slugger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProviderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $providers = User::query()
            ->where('can_provide_services', true)
            ->whereHas('providerProfile')
            ->with(['providerProfile.category', 'mediaAssets'])
            ->when($request->string('q')->toString(), function ($query, string $term) {
                $query->where(function ($inner) use ($term) {
                    $inner->where('name', 'like', '%'.$term.'%')
                        ->orWhereHas('providerProfile', fn ($profile) => $profile->where('title', 'like', '%'.$term.'%'));
                });
            })
            ->when($request->filled('availability'), fn ($query) => $query->whereHas(
                'providerProfile',
                fn ($profile) => $profile->where('availability', $request->string('availability')),
            ))
            ->orderBy('name')
            ->paginate(min($request->integer('per_page', 15), 50))
            ->withQueryString();

        return UserResource::collection($providers)->additional(['message' => null])->response();
    }

    public function show(string $provider): JsonResponse
    {
        $user = $this->findProvider($provider);

        return response()->json([
            'data' => new UserResource($user),
            'message' => null,
        ]);
    }

    public function update(UpdateProviderProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $profile = $user->providerProfile ?? new ProviderProfile([
            'user_id' => $user->id,
            'slug' => Slugger::unique(ProviderProfile::class, $user->name),
            'title' => $user->title ?? $user->name,
        ]);

        $data = $request->validated();
        foreach (['hourly_rate_min', 'hourly_rate_max'] as $money) {
            if (array_key_exists($money, $data) && $data[$money] !== null) {
                $data[$money] = Money::dollarsToMinor($data[$money]);
            }
        }

        $profile->fill($data);
        $profile->user_id = $user->id;
        $profile->save();

        return response()->json([
            'data' => new ProviderProfileResource($profile->refresh()),
            'message' => 'Provider profile updated.',
        ]);
    }

    private function findProvider(string $value): User
    {
        $query = User::query()->where('can_provide_services', true)->with(['providerProfile', 'mediaAssets']);

        $user = ctype_digit($value)
            ? (clone $query)->whereKey($value)->first()
            : null;

        $user ??= User::query()
            ->where('can_provide_services', true)
            ->whereHas('providerProfile', fn ($profile) => $profile->where('slug', $value))
            ->with(['providerProfile', 'mediaAssets'])
            ->first();

        return $user ?? abort(404);
    }
}
