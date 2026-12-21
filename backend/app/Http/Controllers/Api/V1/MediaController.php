<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\MediaAssetResource;
use App\Models\MediaAsset;
use App\Models\Organization;
use App\Models\ProviderProfile;
use App\Services\MediaStorageService;
use App\Services\MediaWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    public function store(Request $request, MediaWorkflowService $workflow, MediaStorageService $storage): JsonResponse
    {
        $source = $request->string('source_type')->toString();

        if ($source === 'external_youtube') {
            $data = $request->validate([
                'youtube_url' => ['required', 'string', 'max:500'],
                'title' => ['nullable', 'string', 'max:180'],
                'vfx_category' => ['nullable', 'string', 'max:80'],
            ]);
            $media = $workflow->submitYoutube($request->user(), $data['youtube_url'], $data['title'] ?? null, $data['vfx_category'] ?? null);
        } elseif ($source === 'rebba_youtube') {
            $data = $request->validate([
                'file' => ['required', 'file'],
                'title' => ['required', 'string', 'max:180'],
                'description' => ['nullable', 'string', 'max:2000'],
                'vfx_category' => ['required', 'string', 'max:80'],
                'category' => ['nullable', 'in:showreel,demo_video'],
                'copyright_ownership' => ['accepted'],
                'permission_to_publish' => ['accepted'],
                'nda_confidentiality' => ['accepted'],
            ]);
            $media = $workflow->submitUpload($request->user(), $request->file('file'), $data);
        } else {
            $data = $request->validate([
                'file' => ['required', 'file'],
                'category' => ['required', 'in:profile_image,studio_logo,cover_image,portfolio_image,project_reference,service_thumbnail'],
                'replace_id' => ['nullable', 'integer'],
            ]);
            $replace = null;
            if (! empty($data['replace_id'])) {
                $replace = MediaAsset::query()->findOrFail($data['replace_id']);
                $this->authorize('update', $replace);
            }
            $media = $storage->storeImage($request->user(), $request->file('file'), $data['category'], $replace);
        }

        return response()->json([
            'data' => new MediaAssetResource($media->load(['reviewLogs', 'publications', 'consent'])),
            'message' => 'Media submitted.',
        ], 201);
    }

    public function mine(Request $request): JsonResponse
    {
        $media = MediaAsset::query()
            ->with(['reviewLogs', 'publications', 'consent'])
            ->where('owner_user_id', $request->user()->id)
            ->whereIn('source_type', ['external_youtube', 'rebba_youtube', 'image'])
            ->latest('id')
            ->get();

        return response()->json([
            'data' => MediaAssetResource::collection($media),
            'message' => null,
        ]);
    }

    public function show(Request $request, MediaAsset $media): JsonResponse
    {
        $this->authorize('view', $media);

        return response()->json([
            'data' => new MediaAssetResource($media->load(['reviewLogs', 'publications', 'consent'])),
            'message' => null,
        ]);
    }

    public function update(Request $request, MediaAsset $media, MediaWorkflowService $workflow): JsonResponse
    {
        $this->authorize('update', $media);
        $data = $request->validate([
            'youtube_url' => ['required', 'string', 'max:500'],
            'title' => ['nullable', 'string', 'max:180'],
        ]);
        $media = $workflow->updateYoutube($media, $data['youtube_url'], $data['title'] ?? null);

        return response()->json([
            'data' => new MediaAssetResource($media->load(['reviewLogs', 'publications', 'consent'])),
            'message' => 'YouTube link updated and sent back for review.',
        ]);
    }

    public function destroy(Request $request, MediaAsset $media, MediaStorageService $storage): JsonResponse
    {
        $this->authorize('delete', $media);
        if ($media->review_status === 'published') {
            $media = app(MediaWorkflowService::class)->requestRemoval($media, $request->user());

            return response()->json([
                'data' => new MediaAssetResource($media->load(['reviewLogs', 'publications', 'consent'])),
                'message' => 'Removal requested.',
            ]);
        }

        $storage->deleteStoredFile($media);
        $media->update([
            'review_status' => 'removed',
            'visibility' => 'private',
            'upload_status' => 'deleted',
            'path' => '',
        ]);

        return response()->json([
            'data' => null,
            'message' => 'Media removed.',
        ]);
    }

    public function access(Request $request, MediaAsset $media): StreamedResponse
    {
        if ($media->source_type !== 'image' || $media->upload_status !== 'stored') {
            abort(404);
        }

        $signed = $request->hasValidSignature();
        $user = $request->user();
        $allowed = $media->visibility === 'public'
            || $signed
            || ($user !== null && $user->can('view', $media));

        if (! $allowed) {
            abort(403);
        }

        if (! Storage::disk($media->disk)->exists($media->path)) {
            abort(404);
        }

        return Storage::disk($media->disk)->response($media->path, $media->original_filename, [
            'Content-Type' => $media->mime ?: 'application/octet-stream',
        ]);
    }

    public function forProvider(string $provider): JsonResponse
    {
        $profile = ProviderProfile::query()
            ->where('slug', $provider)
            ->orWhere('user_id', ctype_digit($provider) ? (int) $provider : 0)
            ->firstOrFail();
        $media = MediaAsset::query()
            ->with(['reviewLogs', 'publications', 'consent'])
            ->where('owner_user_id', $profile->user_id)
            ->where('visibility', 'public')
            ->orderBy('display_order')
            ->get()
            ->filter(fn (MediaAsset $item) => $item->isPubliclyVisible())
            ->values();

        return response()->json([
            'data' => MediaAssetResource::collection($media),
            'message' => null,
        ]);
    }

    public function forStudio(string $organization): JsonResponse
    {
        $studio = Organization::query()->where('slug', $organization)->firstOrFail();
        $media = MediaAsset::query()
            ->with(['reviewLogs', 'publications', 'consent'])
            ->where('organization_id', $studio->id)
            ->where('visibility', 'public')
            ->orderBy('display_order')
            ->get()
            ->filter(fn (MediaAsset $item) => $item->isPubliclyVisible())
            ->values();

        return response()->json([
            'data' => MediaAssetResource::collection($media),
            'message' => null,
        ]);
    }
}
