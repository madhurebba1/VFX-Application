<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpsertPortfolioRequest;
use App\Http\Resources\Api\V1\PortfolioResource;
use App\Models\Portfolio;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class PortfolioController extends Controller
{
    public function show(Portfolio $portfolio): JsonResponse
    {
        return response()->json([
            'data' => new PortfolioResource($portfolio->load('mediaAssets')),
            'message' => null,
        ]);
    }

    public function upsert(UpsertPortfolioRequest $request): JsonResponse
    {
        $user = $request->user();
        $organizationId = $request->input('organization_id');

        if ($organizationId !== null) {
            $organization = \App\Models\Organization::query()->findOrFail($organizationId);
            if (! $user->managesOrganization($organization)) {
                throw ValidationException::withMessages([
                    'organization_id' => ['Choose an organization you manage.'],
                ]);
            }
        }

        $portfolio = Portfolio::create([
            'user_id' => $organizationId === null ? $user->id : null,
            'organization_id' => $organizationId,
            'title' => $request->string('title'),
            'summary' => $request->input('summary'),
        ]);

        return (new PortfolioResource($portfolio))
            ->additional(['message' => 'Portfolio saved.'])
            ->response()
            ->setStatusCode(201);
    }
}
