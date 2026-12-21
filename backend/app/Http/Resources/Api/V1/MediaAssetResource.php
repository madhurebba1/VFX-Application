<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

class MediaAssetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $latestReview = $this->reviewLogs->last();
        $publication = $this->publications->firstWhere('status', 'published');

        return [
            'id' => $this->id,
            'owner_type' => $this->owner_type,
            'source_type' => $this->source_type,
            'category' => $this->category,
            'title' => $this->title,
            'description' => $this->description,
            'vfx_category' => $this->vfx_category,
            'original_filename' => $this->original_filename,
            'mime' => $this->mime,
            'size' => $this->size,
            'external_video_id' => $this->external_id,
            'external_channel_id' => $this->external_channel_id,
            'review_status' => $this->review_status,
            'visibility' => $this->visibility,
            'upload_status' => $this->upload_status,
            'is_primary' => $this->is_primary,
            'display_order' => $this->display_order,
            'submitted_at' => $this->submitted_at,
            'approved_at' => $this->approved_at,
            'published_at' => $this->published_at,
            'review_feedback' => $latestReview?->decision === 'rejected' ? $latestReview->notes : null,
            'publication' => $publication ? [
                'video_id' => $publication->video_id,
                'channel_id' => $publication->channel_id,
                'visibility' => $publication->visibility,
                'status' => $publication->status,
                'published_at' => $publication->published_at,
            ] : null,
            'url' => $this->publicUrl(),
            'consent' => $this->when($request->user()?->isAdmin() || $request->user()?->id === $this->owner_user_id, fn () => $this->consent ? [
                'copyright_ownership' => $this->consent->copyright_ownership,
                'permission_to_publish' => $this->consent->permission_to_publish,
                'nda_confidentiality' => $this->consent->nda_confidentiality,
                'terms_version' => $this->consent->terms_version,
                'consented_at' => $this->consent->consented_at,
            ] : null),
        ];
    }

    private function publicUrl(): ?string
    {
        if (in_array($this->source_type, ['external_youtube', 'rebba_youtube'], true)) {
            $videoId = $this->external_id;
            if ($this->source_type === 'rebba_youtube' && $this->review_status !== 'published') {
                return null;
            }

            return $videoId ? 'https://www.youtube.com/watch?v='.$videoId : null;
        }

        if ($this->source_type !== 'image') {
            return null;
        }

        return URL::temporarySignedRoute('media.access', now()->addMinutes(15), ['media' => $this->id]);
    }
}
