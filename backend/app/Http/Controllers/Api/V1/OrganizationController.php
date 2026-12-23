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
            ->with(['studioProfile', 'mediaAssets'])
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->string('type')))
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->string('q').'%'))
            ->orderBy('name')
            ->paginate(min($request->integer('per_page', 15), 50));

        return OrganizationResource::collection($organizations)->additional(['message' => null])->response();
    }

    public function show(Organization $organization): JsonResponse
    {
        return response()->json([
            'data' => new OrganizationResource($organization->load(['studioProfile', 'mediaAssets'])),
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

    public function members(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('manageMembers', $organization);

        return response()->json([
            'data' => $organization->members()->with('user')->orderBy('id')->get()->map(fn ($member) => [
                'id' => $member->id,
                'role' => $member->role->value,
                'is_primary' => $member->is_primary,
                'user' => [
                    'id' => $member->user->id,
                    'name' => $member->user->name,
                    'email' => $member->user->email,
                    'account_type' => $member->user->account_type?->value,
                ],
            ]),
            'message' => null,
        ]);
    }

    public function updateMember(Request $request, Organization $organization, \App\Models\OrganizationMember $member, OrganizationService $organizations): JsonResponse
    {
        $this->authorize('manageMembers', $organization);
        $data = $request->validate([
            'role' => ['required', 'in:admin,member'],
        ]);

        $updated = $organizations->updateMemberRole(
            $organization,
            $request->user(),
            $member,
            \App\Enums\OrganizationRole::from($data['role']),
        );

        return response()->json([
            'data' => ['id' => $updated->id, 'role' => $updated->role->value],
            'message' => 'Member role updated.',
        ]);
    }

    public function removeMember(Request $request, Organization $organization, \App\Models\OrganizationMember $member, OrganizationService $organizations): JsonResponse
    {
        $this->authorize('manageMembers', $organization);
        $organizations->removeMember($organization, $request->user(), $member);

        return response()->json(['data' => null, 'message' => 'Member removed.']);
    }

    public function invitations(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('invite', $organization);

        return response()->json([
            'data' => $organization->invitations()->latest()->get()->map(fn ($invitation) => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'role' => $invitation->role->value,
                'expires_at' => $invitation->expires_at?->toIso8601String(),
                'accepted_at' => $invitation->accepted_at?->toIso8601String(),
                'declined_at' => $invitation->declined_at?->toIso8601String(),
                'revoked_at' => $invitation->revoked_at?->toIso8601String(),
                'open' => $invitation->isOpen(),
            ]),
            'message' => null,
        ]);
    }

    public function revokeInvitation(Request $request, Organization $organization, \App\Models\OrganizationInvitation $invitation, OrganizationService $organizations): JsonResponse
    {
        $this->authorize('invite', $organization);
        abort_unless($invitation->organization_id === $organization->id, 404);
        $organizations->revokeInvitation($invitation);

        return response()->json(['data' => null, 'message' => 'Invitation revoked.']);
    }

    public function myInvitations(Request $request): JsonResponse
    {
        $invitations = \App\Models\OrganizationInvitation::query()
            ->with('organization')
            ->where('email', $request->user()->email)
            ->latest()
            ->get()
            ->filter(fn ($invitation) => $invitation->isOpen())
            ->values()
            ->map(fn ($invitation) => [
                'id' => $invitation->id,
                'token' => $invitation->token,
                'role' => $invitation->role->value,
                'expires_at' => $invitation->expires_at?->toIso8601String(),
                'organization' => [
                    'id' => $invitation->organization->id,
                    'name' => $invitation->organization->name,
                    'slug' => $invitation->organization->slug,
                    'type' => $invitation->organization->type?->value,
                ],
            ]);

        return response()->json(['data' => $invitations, 'message' => null]);
    }

    public function declineInvitation(Request $request, string $token, OrganizationService $organizations): JsonResponse
    {
        $organizations->decline($request->user(), $token);

        return response()->json(['data' => null, 'message' => 'Invitation declined.']);
    }
}
