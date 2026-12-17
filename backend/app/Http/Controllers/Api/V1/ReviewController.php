<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreReviewRequest;
use App\Http\Resources\Api\V1\ReviewResource;
use App\Models\Organization;
use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;

class ReviewController extends Controller
{
    public function store(StoreReviewRequest $request, ReviewService $reviews): JsonResponse
    {
        $review = $reviews->create($request->user(), $request->validated());

        return (new ReviewResource($review))
            ->additional(['message' => 'Review published.'])
            ->response()
            ->setStatusCode(201);
    }

    public function forUser(string $provider): JsonResponse
    {
        $user = ctype_digit($provider)
            ? User::query()->findOrFail($provider)
            : User::query()->whereHas('providerProfile', fn ($profile) => $profile->where('slug', $provider))->firstOrFail();

        $reviews = $user->reviewsReceived()->with('reviewer')->latest()->get();

        return ReviewResource::collection($reviews)->additional(['message' => null])->response();
    }

    public function forOrganization(Organization $organization): JsonResponse
    {
        $reviews = $organization->reviews()->with('reviewer')->latest()->get();

        return ReviewResource::collection($reviews)->additional(['message' => null])->response();
    }
}
