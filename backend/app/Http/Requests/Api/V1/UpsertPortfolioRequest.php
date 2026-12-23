<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpsertPortfolioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'is_published' => ['sometimes', 'boolean'],
        ];
    }
}
