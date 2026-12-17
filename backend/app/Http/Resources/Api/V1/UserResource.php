<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\AccountType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $showEmail = $viewer && ($viewer->id === $this->id || $viewer->isAdmin());

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->when($showEmail, $this->email),
            'account_type' => $this->account_type?->value,
            'can_hire' => (bool) $this->can_hire,
            'can_provide_services' => (bool) $this->can_provide_services,
            'status' => $this->status?->value,
            'email_verified' => $this->hasVerifiedEmail(),
            'title' => $this->title,
            'location' => $this->location,
            'provider_profile' => new ProviderProfileResource($this->whenLoaded('providerProfile')),
            'organizations' => OrganizationResource::collection($this->whenLoaded('organizations')),
        ];
    }
}
