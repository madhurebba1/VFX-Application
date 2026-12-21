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
            'logo_url' => $this->publicImageUrl('studio_logo') ?: $this->publicImageUrl('profile_image'),
            'cover_url' => $this->publicImageUrl('cover_image'),
            'portfolio_images' => $this->relationLoaded('mediaAssets')
                ? $this->mediaAssets
                    ->filter(fn ($asset) => $asset->category === 'portfolio_image' && $asset->isPubliclyVisible())
                    ->values()
                    ->map(fn ($asset) => [
                        'id' => $asset->id,
                        'title' => $asset->title ?: 'Portfolio image',
                        'url' => $asset->publicUrl(),
                    ])
                : [],
            'studio_profile' => new StudioProfileResource($this->whenLoaded('studioProfile')),
        ];
    }
}
