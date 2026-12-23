<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PortfolioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'summary' => $this->summary,
            'user_id' => $this->user_id,
            'organization_id' => $this->organization_id,
            'category_id' => $this->category_id,
            'is_published' => (bool) $this->is_published,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category?->id,
                'name' => $this->category?->name,
                'slug' => $this->category?->slug,
            ]),
            'media' => $this->whenLoaded('mediaAssets', fn () => $this->mediaAssets->map(fn ($asset) => [
                'id' => $asset->id,
                'title' => $asset->title,
                'kind' => $asset->kind?->value,
                'mime' => $asset->mime,
                'size' => $asset->size,
            ])),
        ];
    }
}
