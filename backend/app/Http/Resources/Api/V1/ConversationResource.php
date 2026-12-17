<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $pivot = $viewer ? $this->users->firstWhere('id', $viewer->id)?->pivot : null;
        $lastRead = $pivot?->last_read_at;

        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'subject' => $this->subject,
            'participants' => UserResource::collection($this->whenLoaded('users')),
            'unread_count' => $this->when($viewer !== null, function () use ($viewer, $lastRead) {
                return $this->messages()
                    ->where('sender_user_id', '!=', $viewer->id)
                    ->when($lastRead, fn ($query) => $query->where('created_at', '>', $lastRead))
                    ->count();
            }),
        ];
    }
}
