<?php

namespace App\Http\Resources\Api\V1;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProviderProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'discipline' => $this->discipline,
            'category_id' => $this->category_id,
            'location' => $this->location,
            'bio' => $this->bio,
            'short_description' => $this->short_description,
            'years_experience' => $this->years_experience,
            'availability' => $this->availability?->value,
            'hourly_rate_min' => Money::minorToDollars($this->hourly_rate_min),
            'hourly_rate_max' => Money::minorToDollars($this->hourly_rate_max),
            'skills' => $this->skills ?? [],
            'software' => $this->software ?? [],
            'showreel' => [
                'title' => $this->showreel_title,
                'video_id' => $this->showreel_video_id,
            ],
        ];
    }
}
