<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'assignment_id' => $this->assignment_id,
            'rating' => $this->rating,
            'body' => $this->body,
            'reviewer' => new UserResource($this->whenLoaded('reviewer')),
            'subject_user_id' => $this->subject_user_id,
            'subject_organization_id' => $this->subject_organization_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
