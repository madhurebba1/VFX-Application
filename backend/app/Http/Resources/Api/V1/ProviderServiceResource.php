<?php

namespace App\Http\Resources\Api\V1;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProviderServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'service_id' => $this->service_id,
            'title' => $this->title ?: $this->service?->name,
            'summary' => $this->summary,
            'availability' => $this->availability,
            'price_min' => Money::minorToMajor($this->price_min),
            'price_max' => Money::minorToMajor($this->price_max),
            'currency' => $this->currency,
            'is_published' => (bool) $this->is_published,
            'service' => new ServiceResource($this->whenLoaded('service')),
        ];
    }
}
