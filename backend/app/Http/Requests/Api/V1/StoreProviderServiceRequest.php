<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreProviderServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can_provide_services;
    }

    public function rules(): array
    {
        return [
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'title' => ['nullable', 'string', 'max:160'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'availability' => ['nullable', 'string', 'in:available,limited,booked'],
            'price_min' => ['nullable', 'integer', 'min:1'],
            'price_max' => ['nullable', 'integer', 'min:1'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'is_published' => ['sometimes', 'boolean'],
        ];
    }
}
