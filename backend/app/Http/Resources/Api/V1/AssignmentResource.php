<?php

namespace App\Http\Resources\Api\V1;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $terms = is_array($this->commercial_terms) ? $this->commercial_terms : [];

        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'proposal_id' => $this->proposal_id,
            'status' => $this->status?->value,
            'agreed_budget' => Money::minorToMajor($this->agreed_budget),
            'currency' => $this->currency,
            'payer' => [
                'user_id' => $this->payer_user_id,
                'organization_id' => $this->organization_id,
                'name' => $terms['payer_name'] ?? null,
                'organization_name' => $terms['payer_organization_name'] ?? null,
            ],
            'payee' => [
                'user_id' => $this->assignee_user_id,
                'organization_id' => $this->payee_organization_id,
                'type' => $this->payee_type?->value,
                'name' => $terms['payee_name'] ?? null,
                'organization_name' => $terms['payee_organization_name'] ?? null,
            ],
            'terms' => [
                'role_title' => $terms['role_title'] ?? null,
                'letter' => $terms['letter'] ?? null,
                'rate' => $terms['rate'] ?? null,
                'availability' => $terms['availability'] ?? null,
                'estimated_days' => $terms['estimated_days'] ?? null,
            ],
            'snapshot_version' => $this->snapshot_version,
            'deadline' => $this->deadline?->toDateString(),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'assignee' => new UserResource($this->whenLoaded('assignee')),
            'project' => new ProjectResource($this->whenLoaded('project')),
        ];
    }
}
