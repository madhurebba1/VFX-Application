<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreInvitationRequest;
use App\Http\Requests\Api\V1\StoreOrganizationRequest;
use App\Http\Requests\Api\V1\UpdateOrganizationRequest;
use App\Http\Resources\Api\V1\OrganizationResource;
use App\Models\Organization;
use App\Services\OrganizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizations = Organization::query()
            ->with('studioProfile')
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->string('type')))
            ->orderBy('name')
            ->paginate(min($request->integer('per_page', 15), 50));

        return OrganizationResource::collection($organizations)->additional(['message' => null])->response();
    }

    public function show(Organization $organization): JsonResponse
    {
        return response()->json([
            'data' => new OrganizationResource($organization->load('studioProfile')),
            'message' => null,
        ]);
    }

    public function store(StoreOrganizationRequest $request, OrganizationService $organizations): JsonResponse
    {
        $organization = $organizations->create($request->user(), $request->validated());

        return (new OrganizationResource($organization))
            ->additional(['message' => 'Organization created.'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateOrganizationRequest $request, Organization $organization, OrganizationService $organizations): JsonResponse
    {
        $updated = $organizations->update($organization, $request->validated());

        return response()->json([
            'data' => new OrganizationResource($updated->load('studioProfile')),
            'message' => 'Organization updated.',
        ]);
    }

    public function invite(StoreInvitationRequest $request, Organization $organization, OrganizationService $organizations): JsonResponse
    {
        $invitation = $organizations->invite(
            $organization,
            $request->user(),
            $request->string('email')->toString(),
            \App\Enums\OrganizationRole::from($request->string('role')->toString()),
        );

        return response()->json([
            'data' => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'role' => $invitation->role->value,
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ],
            'message' => 'Invitation created.',
        ], 201);
    }

    public function acceptInvitation(Request $request, string $token, OrganizationService $organizations): JsonResponse
    {
        $member = $organizations->accept($request->user(), $token);

        return response()->json([
            'data' => [
                'organization_id' => $member->organization_id,
                'role' => $member->role->value,
            ],
            'message' => 'Invitation accepted.',
        ]);
    }
}
