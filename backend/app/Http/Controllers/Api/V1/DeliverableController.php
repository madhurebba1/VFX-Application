<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DeliverableStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReviewDeliverableRequest;
use App\Http\Requests\Api\V1\StoreDeliverableRequest;
use App\Http\Resources\Api\V1\DeliverableResource;
use App\Models\Assignment;
use App\Models\Deliverable;
use App\Services\DeliverableService;
use App\Services\PrivateMediaStore;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DeliverableController extends Controller
{
    public function index(Request $request, Assignment $assignment)
    {
        $this->authorize('view', $assignment);
        $deliverables = $assignment->deliverables()->orderBy('version')->get();

        return DeliverableResource::collection($deliverables)->additional(['message' => null])->response();
    }

    public function store(StoreDeliverableRequest $request, Assignment $assignment, DeliverableService $deliverables)
    {
        $deliverable = $deliverables->submit(
            $assignment,
            $request->user(),
            $request->file('file'),
            $request->string('title')->toString(),
            $request->input('notes'),
            $request->input('description'),
        );

        return (new DeliverableResource($deliverable))
            ->additional(['message' => 'Deliverable submitted.'])
            ->response()
            ->setStatusCode(201);
    }

    public function review(ReviewDeliverableRequest $request, Deliverable $deliverable, DeliverableService $deliverables)
    {
        $updated = $deliverables->review(
            $deliverable,
            $request->user(),
            DeliverableStatus::from($request->string('status')->toString()),
            $request->input('review_notes'),
        );

        return response()->json([
            'data' => new DeliverableResource($updated),
            'message' => 'Deliverable reviewed.',
        ]);
    }

    public function download(Request $request, Deliverable $deliverable, PrivateMediaStore $media): StreamedResponse
    {
        $this->authorize('view', $deliverable);
        abort_if(blank($deliverable->path), 404);

        return $media->download($deliverable->disk, $deliverable->path, $deliverable->original_name ?? 'deliverable');
    }
}
