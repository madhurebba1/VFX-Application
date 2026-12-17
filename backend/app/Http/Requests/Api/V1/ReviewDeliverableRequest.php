<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewDeliverableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('review', $this->route('deliverable')) ?? false;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['accepted', 'revision_requested', 'rejected'])],
            'review_notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
