<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'summary' => $this->summary,
            'description' => $this->description,
            'tools' => $this->tools ?? [],
            'examples' => $this->examples ?? [],
            'image_url' => null,
            'category' => new CategoryResource($this->whenLoaded('category')),
        ];
    }
}
