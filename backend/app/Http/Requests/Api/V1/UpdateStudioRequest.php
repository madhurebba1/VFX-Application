<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStudioRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organization = $this->route('organization');

        return $organization !== null && ($this->user()?->can('update', $organization) ?? false);
    }

    public function rules(): array
    {
        return [
            'headline' => ['sometimes', 'nullable', 'string', 'max:160'],
            'about' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'team_size' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'size_category' => ['sometimes', 'nullable', Rule::in(['boutique', 'mid', 'large'])],
            'founded' => ['sometimes', 'nullable', 'string', 'max:20'],
            'location' => ['sometimes', 'nullable', 'string', 'max:160'],
            'specializations' => ['sometimes', 'array'],
            'services' => ['sometimes', 'array'],
            'showreel_title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'showreel_video_id' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }
}
