<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'type' => $this->type?->value,
            'location' => $this->location,
            'website' => $this->website,
            'about' => $this->about,
            'studio_profile' => new StudioProfileResource($this->whenLoaded('studioProfile')),
        ];
    }
}
