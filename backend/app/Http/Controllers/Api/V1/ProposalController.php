<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ProposalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreProposalRequest;
use App\Http\Requests\Api\V1\UpdateProposalStatusRequest;
use App\Http\Resources\Api\V1\AssignmentResource;
use App\Http\Resources\Api\V1\ProposalResource;
use App\Models\Project;
use App\Models\Proposal;
use App\Services\AssignmentService;
use App\Services\ProposalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProposalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $proposals = Proposal::query()
            ->with(['project.category', 'user.providerProfile'])
            ->where(function ($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->orWhereHas('project', function ($project) use ($user) {
                        $project->where('owner_user_id', $user->id)
                            ->orWhereIn('organization_id', $user->managedOrganizationIds());
                    });
            })
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 50));

        return ProposalResource::collection($proposals)->additional(['message' => null])->response();
    }

    public function indexForProject(Request $request, Project $project): JsonResponse
    {
        $this->authorize('update', $project);
        $proposals = $project->proposals()->with(['user.providerProfile', 'portfolios'])->latest()->get();

        return ProposalResource::collection($proposals)->additional(['message' => null])->response();
    }

    public function show(Request $request, Proposal $proposal): JsonResponse
    {
        $this->authorize('view', $proposal);

        return response()->json([
            'data' => new ProposalResource($proposal->load(['user.providerProfile', 'project.category', 'portfolios'])),
            'message' => null,
        ]);
    }

    public function store(StoreProposalRequest $request, Project $project, ProposalService $proposals): JsonResponse
    {
        $proposal = $proposals->submit($project, $request->user(), $request->validated());

        return (new ProposalResource($proposal))
            ->additional(['message' => 'Proposal submitted.'])
            ->response()
            ->setStatusCode(201);
    }

    public function updateStatus(
        UpdateProposalStatusRequest $request,
        Proposal $proposal,
        ProposalService $proposals,
        AssignmentService $assignments,
    ): JsonResponse {
        $status = ProposalStatus::from($request->string('status')->toString());

        if ($status === ProposalStatus::Accepted) {
            $this->authorize('accept', $proposal);
            $assignment = $assignments->accept($proposal, $request->user());

            return response()->json([
                'data' => [
                    'proposal' => new ProposalResource($proposal->refresh()->load(['user.providerProfile', 'project'])),
                    'assignment' => new AssignmentResource($assignment),
                ],
                'message' => 'Proposal accepted.',
            ]);
        }

        $updated = $proposals->changeStatus($proposal, $request->user(), $status);

        return response()->json([
            'data' => new ProposalResource($updated),
            'message' => 'Proposal updated.',
        ]);
    }
}
