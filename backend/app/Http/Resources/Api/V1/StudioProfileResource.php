<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudioProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'headline' => $this->headline,
            'about' => $this->about,
            'team_size' => $this->team_size,
            'size_category' => $this->size_category,
            'founded' => $this->founded,
            'location' => $this->location,
            'specializations' => $this->specializations ?? [],
            'services' => $this->services ?? [],
            'showreel' => [
                'title' => $this->showreel_title,
                'video_id' => $this->showreel_video_id,
            ],
        ];
    }
}
