<?php

namespace App\Http\Resources\Api\V1;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'owner_id' => $this->owner_user_id,
            'organization_id' => $this->organization_id,
            'title' => $this->title,
            'summary' => $this->summary,
            'overview' => $this->overview,
            'requirements' => $this->requirements,
            'project_type' => $this->project_type?->value,
            'status' => $this->status?->value,
            'budget_min' => Money::minorToDollars($this->budget_min),
            'budget_max' => Money::minorToDollars($this->budget_max),
            'currency' => $this->currency,
            'deadline' => $this->deadline?->toDateString(),
            'shot_count' => $this->shot_count,
            'timeline' => $this->timeline,
            'nda_required' => (bool) $this->nda_required,
            'skills' => $this->skills ?? [],
            'software' => $this->software ?? [],
            'deliverables' => $this->deliverables ?? [],
            'experience_preference' => $this->experience_preference,
            'production_details' => $this->production_details,
            'published_at' => $this->published_at?->toIso8601String(),
            'thumbnail_url' => null,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'organization' => new OrganizationResource($this->whenLoaded('organization')),
            'owner' => new UserResource($this->whenLoaded('owner')),
            'attachments' => ProjectAttachmentResource::collection($this->whenLoaded('attachments')),
        ];
    }
}
