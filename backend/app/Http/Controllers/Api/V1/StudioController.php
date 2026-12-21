<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrganizationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateStudioRequest;
use App\Http\Resources\Api\V1\OrganizationResource;
use App\Models\Organization;
use App\Models\StudioProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $studios = Organization::query()
            ->where('type', OrganizationType::VfxStudio)
            ->whereHas('studioProfile')
            ->with(['studioProfile', 'mediaAssets'])
            ->when($request->string('q')->toString(), fn ($query, string $term) => $query->where('name', 'like', '%'.$term.'%'))
            ->orderBy('name')
            ->paginate(min($request->integer('per_page', 15), 50));

        return OrganizationResource::collection($studios)->additional(['message' => null])->response();
    }

    public function show(Organization $organization): JsonResponse
    {
        abort_unless($organization->type === OrganizationType::VfxStudio, 404);

        return response()->json([
            'data' => new OrganizationResource($organization->load(['studioProfile', 'mediaAssets'])),
            'message' => null,
        ]);
    }

    public function update(UpdateStudioRequest $request, Organization $organization): JsonResponse
    {
        abort_unless($organization->type === OrganizationType::VfxStudio, 404);
        $profile = $organization->studioProfile ?? new StudioProfile(['organization_id' => $organization->id]);
        $profile->fill($request->validated());
        $profile->organization_id = $organization->id;
        $profile->save();

        return response()->json([
            'data' => new OrganizationResource($organization->load('studioProfile')),
            'message' => 'Studio profile updated.',
        ]);
    }
}
