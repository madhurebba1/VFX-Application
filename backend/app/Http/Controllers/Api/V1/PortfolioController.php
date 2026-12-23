<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpsertPortfolioRequest;
use App\Http\Resources\Api\V1\PortfolioResource;
use App\Models\Organization;
use App\Models\Portfolio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PortfolioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Portfolio::class);
        $user = $request->user();

        $portfolios = Portfolio::query()
            ->with(['mediaAssets', 'category'])
            ->where(function ($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->orWhereIn('organization_id', $user->managedOrganizationIds());
            })
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 50));

        return PortfolioResource::collection($portfolios)->additional(['message' => null])->response();
    }

    public function show(Portfolio $portfolio): JsonResponse
    {
        $this->authorize('view', $portfolio);

        return response()->json([
            'data' => new PortfolioResource($portfolio->load(['mediaAssets', 'category'])),
            'message' => null,
        ]);
    }

    public function upsert(UpsertPortfolioRequest $request): JsonResponse
    {
        $user = $request->user();
        $organizationId = $request->input('organization_id');

        if ($organizationId !== null) {
            $organization = Organization::query()->findOrFail($organizationId);
            if (! $user->managesOrganization($organization)) {
                throw ValidationException::withMessages([
                    'organization_id' => ['Choose an organization you manage.'],
                ]);
            }
        }

        $portfolio = Portfolio::create([
            'user_id' => $organizationId === null ? $user->id : null,
            'organization_id' => $organizationId,
            'category_id' => $request->input('category_id'),
            'title' => $request->string('title'),
            'summary' => $request->input('summary'),
            'is_published' => $request->boolean('is_published', true),
        ]);

        return (new PortfolioResource($portfolio->load('category')))
            ->additional(['message' => 'Portfolio saved.'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpsertPortfolioRequest $request, Portfolio $portfolio): JsonResponse
    {
        $this->authorize('update', $portfolio);

        $portfolio->update([
            'title' => $request->string('title'),
            'summary' => $request->input('summary'),
            'category_id' => $request->input('category_id'),
            'is_published' => $request->boolean('is_published', $portfolio->is_published),
        ]);

        return response()->json([
            'data' => new PortfolioResource($portfolio->refresh()->load(['mediaAssets', 'category'])),
            'message' => 'Portfolio updated.',
        ]);
    }

    public function destroy(Request $request, Portfolio $portfolio): JsonResponse
    {
        $this->authorize('delete', $portfolio);
        $portfolio->delete();

        return response()->json([
            'data' => null,
            'message' => 'Portfolio deleted.',
        ]);
    }
}
