<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssignmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateAssignmentRequest;
use App\Http\Resources\Api\V1\AssignmentResource;
use App\Models\Assignment;
use App\Services\AssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssignmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $assignments = Assignment::query()
            ->with(['project.category', 'assignee.providerProfile'])
            ->when(! $user->isAdmin() && ! $user->isFinanceAdmin(), function ($query) use ($user) {
                $query->where(function ($visible) use ($user) {
                    $visible->where('assignee_user_id', $user->id)
                        ->orWhereIn('payee_organization_id', $user->managedOrganizationIds())
                        ->orWhereHas('project', function ($project) use ($user) {
                            $project->where('owner_user_id', $user->id)
                                ->orWhereIn('organization_id', $user->managedOrganizationIds());
                        });
                });
            })
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 50));

        return AssignmentResource::collection($assignments)->additional(['message' => null])->response();
    }

    public function show(Request $request, Assignment $assignment): JsonResponse
    {
        $this->authorize('view', $assignment);

        return response()->json([
            'data' => new AssignmentResource($assignment->load(['project.category', 'assignee.providerProfile', 'proposal'])),
            'message' => null,
        ]);
    }

    public function update(UpdateAssignmentRequest $request, Assignment $assignment, AssignmentService $assignments): JsonResponse
    {
        $updated = $assignments->update(
            $assignment,
            $request->user(),
            AssignmentStatus::from($request->string('status')->toString()),
        );

        return response()->json([
            'data' => new AssignmentResource($updated->load(['project', 'assignee'])),
            'message' => 'Assignment updated.',
        ]);
    }
}
