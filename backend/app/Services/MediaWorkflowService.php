<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Models\MediaAsset;
use App\Models\MediaConsentRecord;
use App\Models\MediaPublication;
use App\Models\MediaReviewLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MediaWorkflowService
{
    public function __construct(
        private YoutubeLinkService $youtube,
        private MediaStorageService $storage,
    ) {}

    public function submitYoutube(User $user, string $url, ?string $title, ?string $category): MediaAsset
    {
        $videoId = $this->youtube->extractId($url);
        $verified = $this->youtube->verify($videoId);

        return MediaAsset::query()->create([
            'owner_user_id' => $user->id,
            'organization_id' => $user->organizations()->value('organizations.id'),
            'owner_type' => $user->account_type->value,
            'disk' => 'youtube',
            'path' => $videoId,
            'storage_provider' => 'youtube',
            'kind' => 'video',
            'source_type' => 'external_youtube',
            'category' => 'showreel',
            'mime' => null,
            'size' => 0,
            'external_id' => $videoId,
            'external_channel_id' => $verified['channel_id'],
            'title' => $title ?: ($verified['title'] ?: 'Showreel'),
            'vfx_category' => $category,
            'review_status' => 'pending_review',
            'visibility' => 'private',
            'upload_status' => 'stored',
            'submitted_at' => now(),
        ]);
    }

    public function updateYoutube(MediaAsset $media, string $url, ?string $title): MediaAsset
    {
        if ($media->source_type !== 'external_youtube') {
            throw ValidationException::withMessages([
                'youtube_url' => ['Only a YouTube link submission can be updated this way.'],
            ]);
        }

        $videoId = $this->youtube->extractId($url);
        $verified = $this->youtube->verify($videoId);

        $media->update([
            'path' => $videoId,
            'external_id' => $videoId,
            'external_channel_id' => $verified['channel_id'],
            'title' => $title ?: ($verified['title'] ?: $media->title),
            'review_status' => 'pending_review',
            'visibility' => 'private',
            'approved_at' => null,
            'published_at' => null,
            'submitted_at' => now(),
        ]);

        return $media->refresh();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function submitUpload(User $user, UploadedFile $file, array $input): MediaAsset
    {
        foreach (['copyright_ownership', 'permission_to_publish', 'nda_confidentiality'] as $field) {
            if (! filter_var($input[$field] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                throw ValidationException::withMessages([
                    $field => ['Confirm copyright, publication permission, and NDA confidentiality before submitting.'],
                ]);
            }
        }

        $stored = $this->storage->storeVideo($user, $file);

        return DB::transaction(function () use ($user, $stored, $input) {
            $media = MediaAsset::query()->create([
                'owner_user_id' => $user->id,
                'organization_id' => $user->organizations()->value('organizations.id'),
                'owner_type' => $user->account_type->value,
                'disk' => $stored['disk'],
                'path' => $stored['path'],
                'original_filename' => $stored['original_filename'],
                'storage_provider' => 'local',
                'kind' => 'video',
                'source_type' => 'rebba_youtube',
                'category' => ($input['category'] ?? 'demo_video') === 'showreel' ? 'showreel' : 'demo_video',
                'mime' => $stored['mime'],
                'size' => $stored['size'],
                'title' => $input['title'],
                'description' => $input['description'] ?? null,
                'vfx_category' => $input['vfx_category'] ?? null,
                'review_status' => 'pending_review',
                'visibility' => 'private',
                'upload_status' => 'stored',
                'submitted_at' => now(),
            ]);

            MediaConsentRecord::query()->create([
                'media_asset_id' => $media->id,
                'owner_user_id' => $user->id,
                'copyright_ownership' => true,
                'permission_to_publish' => true,
                'nda_confidentiality' => true,
                'terms_version' => (string) config('marketplace.media_terms_version', '2026-12'),
                'consented_at' => now(),
            ]);

            return $media;
        });
    }

    public function approve(MediaAsset $media, User $admin, ?string $notes): MediaAsset
    {
        $this->assertAdmin($admin);
        $status = $media->source_type === 'external_youtube' ? 'approved' : 'approved';
        $media->update([
            'review_status' => $status,
            'visibility' => $media->source_type === 'external_youtube' ? 'public' : 'private',
            'approved_at' => now(),
        ]);
        $this->log($media, $admin, 'approved', $notes);

        return $media->refresh();
    }

    public function reject(MediaAsset $media, User $admin, string $reason): MediaAsset
    {
        $this->assertAdmin($admin);
        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => ['A rejection reason is required.'],
            ]);
        }

        $media->update([
            'review_status' => 'rejected',
            'visibility' => 'private',
        ]);
        $this->log($media, $admin, 'rejected', $reason);

        return $media->refresh();
    }

    public function publish(MediaAsset $media, User $admin, string $videoId, string $channelId, string $visibility): MediaAsset
    {
        $this->assertAdmin($admin);

        $existing = MediaPublication::query()
            ->where('media_asset_id', $media->id)
            ->where('status', 'published')
            ->exists();

        if ($existing) {
            throw new ConflictException('This video already has a publication record.');
        }

        if ($media->source_type !== 'rebba_youtube' || $media->review_status !== 'approved') {
            throw ValidationException::withMessages([
                'media' => ['Only an approved RebbaStudio upload can be recorded as published.'],
            ]);
        }

        MediaPublication::query()->create([
            'media_asset_id' => $media->id,
            'provider' => 'youtube',
            'channel_id' => $channelId,
            'video_id' => $videoId,
            'visibility' => $visibility,
            'status' => 'published',
            'published_by' => $admin->id,
            'published_at' => now(),
        ]);

        $media->update([
            'external_id' => $videoId,
            'external_channel_id' => $channelId,
            'review_status' => 'published',
            'visibility' => $visibility === 'public' ? 'public' : 'private',
            'published_at' => now(),
        ]);
        $this->log($media, $admin, 'published', 'Manual YouTube publication recorded.');

        return $media->refresh();
    }

    public function requestRemoval(MediaAsset $media, User $user): MediaAsset
    {
        if ($media->owner_user_id !== $user->id) {
            abort(403);
        }

        $media->update(['review_status' => 'removal_requested']);

        return $media->refresh();
    }

    public function remove(MediaAsset $media, User $admin, ?string $notes): MediaAsset
    {
        $this->assertAdmin($admin);

        MediaPublication::query()
            ->where('media_asset_id', $media->id)
            ->where('status', 'published')
            ->update([
                'status' => 'removed',
                'unpublished_at' => now(),
            ]);

        $media->update([
            'review_status' => 'removed',
            'visibility' => 'private',
        ]);
        $this->log($media, $admin, 'removed', $notes);

        return $media->refresh();
    }

    private function log(MediaAsset $media, User $admin, string $decision, ?string $notes): void
    {
        MediaReviewLog::query()->create([
            'media_asset_id' => $media->id,
            'admin_user_id' => $admin->id,
            'decision' => $decision,
            'notes' => $notes,
            'decided_at' => now(),
        ]);
    }

    private function assertAdmin(User $user): void
    {
        if (! $user->isAdmin()) {
            abort(403, 'Only an administrator can review media.');
        }
    }
}
