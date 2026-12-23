<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ProjectStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreProjectRequest;
use App\Http\Requests\Api\V1\UpdateProjectRequest;
use App\Http\Resources\Api\V1\ProjectAttachmentResource;
use App\Http\Resources\Api\V1\ProjectResource;
use App\Models\Project;
use App\Models\ProjectAttachment;
use App\Services\PrivateMediaStore;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Project::query()->with(['category', 'organization', 'owner']);
        $viewer = $request->user();

        if ($request->boolean('mine') && $viewer) {
            $query->where(function ($owned) use ($viewer) {
                $owned->where('owner_user_id', $viewer->id)
                    ->orWhereIn('organization_id', $viewer->managedOrganizationIds());
            });
        } else {
            $query->where('status', ProjectStatus::Open->value);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('category')) {
            $query->whereHas('category', fn ($category) => $category->where('slug', $request->string('category')));
        }

        if ($request->filled('q')) {
            $term = $request->string('q')->toString();
            $query->where(function ($inner) use ($term) {
                $inner->where('title', 'like', '%'.$term.'%')
                    ->orWhere('summary', 'like', '%'.$term.'%');
            });
        }

        $sort = $request->string('sort', 'published_at')->toString();
        $direction = $request->string('direction', 'desc')->toString() === 'asc' ? 'asc' : 'desc';
        $column = in_array($sort, ['published_at', 'deadline', 'budget_min', 'created_at'], true) ? $sort : 'published_at';
        $query->orderBy($column, $direction);

        $projects = $query->paginate(min($request->integer('per_page', 15), 50))->withQueryString();

        return ProjectResource::collection($projects)->additional(['message' => null])->response();
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        $this->authorize('view', $project);

        return response()->json([
            'data' => new ProjectResource($project->load(['category', 'organization', 'owner', 'attachments'])),
            'message' => null,
        ]);
    }

    public function store(StoreProjectRequest $request, ProjectService $projects): JsonResponse
    {
        $project = $projects->create($request->user(), $request->validated());

        return (new ProjectResource($project))
            ->additional(['message' => 'Project saved.'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateProjectRequest $request, Project $project, ProjectService $projects): JsonResponse
    {
        $updated = $projects->update($project, $request->validated());

        return response()->json([
            'data' => new ProjectResource($updated),
            'message' => 'Project updated.',
        ]);
    }

    public function destroy(Request $request, Project $project): JsonResponse
    {
        $this->authorize('delete', $project);
        $project->delete();

        return response()->json(['data' => null, 'message' => 'Project deleted.'], 200);
    }

    public function publish(Request $request, Project $project, ProjectService $projects): JsonResponse
    {
        $this->authorize('update', $project);

        return response()->json([
            'data' => new ProjectResource($projects->publish($project)),
            'message' => 'Project published.',
        ]);
    }

    public function close(Request $request, Project $project, ProjectService $projects): JsonResponse
    {
        $this->authorize('update', $project);

        return response()->json([
            'data' => new ProjectResource($projects->close($project)),
            'message' => 'Project closed.',
        ]);
    }

    public function reopen(Request $request, Project $project, ProjectService $projects): JsonResponse
    {
        $this->authorize('update', $project);

        return response()->json([
            'data' => new ProjectResource($projects->reopen($project)),
            'message' => 'Project reopened as a draft.',
        ]);
    }

    public function storeAttachment(Request $request, Project $project, PrivateMediaStore $media): JsonResponse
    {
        $this->authorize('update', $project);
        $request->validate([
            'file' => ['required', 'file', 'max:'.(int) config('marketplace.upload_max_kb', 51200)],
        ]);

        $stored = $media->put($request->file('file'), 'projects/'.$project->id);
        $attachment = $project->attachments()->create([
            'disk' => $stored->disk,
            'path' => $stored->path,
            'original_name' => $stored->originalName,
            'mime' => $stored->mime,
            'size' => $stored->size,
        ]);

        return (new ProjectAttachmentResource($attachment))
            ->additional(['message' => 'Attachment stored.'])
            ->response()
            ->setStatusCode(201);
    }

    public function downloadAttachment(Request $request, Project $project, ProjectAttachment $attachment, PrivateMediaStore $media): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($attachment->project_id === $project->id, 404);
        $this->authorize('downloadFiles', $project);

        return $media->download($attachment->disk, $attachment->path, $attachment->original_name);
    }
}
