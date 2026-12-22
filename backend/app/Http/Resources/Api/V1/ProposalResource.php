<?php

namespace App\Http\Resources\Api\V1;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProposalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'status' => $this->status?->value,
            'role_title' => $this->role_title,
            'letter' => $this->letter,
            'rate' => $this->rate,
            'estimated_cost' => Money::minorToMajor($this->estimated_cost),
            'currency' => $this->currency,
            'payee_type' => $this->payee_type?->value,
            'payee_organization_id' => $this->payee_organization_id,
            'estimated_days' => $this->estimated_days,
            'availability' => $this->availability?->value,
            'user' => new UserResource($this->whenLoaded('user')),
            'project' => new ProjectResource($this->whenLoaded('project')),
            'portfolio_ids' => $this->whenLoaded('portfolios', fn () => $this->portfolios->pluck('id')),
        ];
    }
}
