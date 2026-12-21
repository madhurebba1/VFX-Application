<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\MediaAssetResource;
use App\Models\MediaAsset;
use App\Services\MediaWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminMediaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $query = MediaAsset::query()
            ->with(['owner', 'reviewLogs', 'publications', 'consent'])
            ->whereIn('source_type', ['external_youtube', 'rebba_youtube']);

        if ($request->filled('source_type')) {
            $query->where('source_type', $request->string('source_type'));
        }
        if ($request->filled('review_status')) {
            $query->where('review_status', $request->string('review_status'));
        }

        return response()->json([
            'data' => MediaAssetResource::collection($query->latest('id')->get()),
            'message' => null,
        ]);
    }

    public function show(Request $request, MediaAsset $media): JsonResponse
    {
        $this->authorize('review', $media);

        return response()->json([
            'data' => new MediaAssetResource($media->load(['reviewLogs', 'publications', 'consent', 'owner'])),
            'message' => null,
        ]);
    }

    public function approve(Request $request, MediaAsset $media, MediaWorkflowService $workflow): JsonResponse
    {
        $this->authorize('review', $media);
        $media = $workflow->approve($media, $request->user(), $request->string('notes')->toString() ?: null);

        return response()->json([
            'data' => new MediaAssetResource($media->load(['reviewLogs', 'publications', 'consent'])),
            'message' => 'Submission approved.',
        ]);
    }

    public function reject(Request $request, MediaAsset $media, MediaWorkflowService $workflow): JsonResponse
    {
        $this->authorize('review', $media);
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $media = $workflow->reject($media, $request->user(), $data['reason']);

        return response()->json([
            'data' => new MediaAssetResource($media->load(['reviewLogs', 'publications', 'consent'])),
            'message' => 'Submission rejected.',
        ]);
    }

    public function publish(Request $request, MediaAsset $media, MediaWorkflowService $workflow): JsonResponse
    {
        $this->authorize('review', $media);
        $data = $request->validate([
            'video_id' => ['required', 'string', 'size:11'],
            'channel_id' => ['required', 'string', 'max:64'],
            'visibility' => ['required', 'in:public,unlisted,private'],
        ]);
        $media = $workflow->publish($media, $request->user(), $data['video_id'], $data['channel_id'], $data['visibility']);

        return response()->json([
            'data' => new MediaAssetResource($media->load(['reviewLogs', 'publications', 'consent'])),
            'message' => 'Publication recorded. The YouTube API was not called.',
        ]);
    }

    public function remove(Request $request, MediaAsset $media, MediaWorkflowService $workflow): JsonResponse
    {
        $this->authorize('review', $media);
        $media = $workflow->remove($media, $request->user(), $request->string('notes')->toString() ?: null);

        return response()->json([
            'data' => new MediaAssetResource($media->load(['reviewLogs', 'publications', 'consent'])),
            'message' => 'Media removed from display.',
        ]);
    }

    public function preview(Request $request, MediaAsset $media): StreamedResponse
    {
        $this->authorize('preview', $media);
        if ($media->source_type !== 'rebba_youtube' || ! Storage::disk($media->disk)->exists($media->path)) {
            abort(404);
        }

        return Storage::disk($media->disk)->response($media->path, $media->original_filename, [
            'Content-Type' => $media->mime ?: 'video/mp4',
        ]);
    }

    private function authorizeAdmin(Request $request): void
    {
        if (! $request->user()?->isAdmin()) {
            abort(403);
        }
    }
}
