<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProviderProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can_provide_services;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:160'],
            'discipline' => ['sometimes', 'nullable', 'string', 'max:160'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'location' => ['sometimes', 'nullable', 'string', 'max:160'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'short_description' => ['sometimes', 'nullable', 'string', 'max:280'],
            'years_experience' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:60'],
            'availability' => ['sometimes', Rule::in(['available', 'limited', 'booked'])],
            'hourly_rate_min' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'hourly_rate_max' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'skills' => ['sometimes', 'array'],
            'skills.*' => ['string', 'max:80'],
            'software' => ['sometimes', 'array'],
            'software.*' => ['string', 'max:80'],
            'showreel_title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'showreel_video_id' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }
}
