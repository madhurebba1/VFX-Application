<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', [\App\Models\Proposal::class, $this->route('project')]) ?? false;
    }

    public function rules(): array
    {
        return [
            'role_title' => ['required_without:role', 'nullable', 'string', 'max:160'],
            'role' => ['required_without:role_title', 'nullable', 'string', 'max:160'],
            'letter' => ['required', 'string', 'min:20', 'max:5000'],
            'rate' => ['required_without:estimated_cost', 'nullable', 'string', 'max:120'],
            'estimated_cost' => ['required_without:rate', 'nullable', 'integer', 'min:1'],
            'estimated_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'availability' => ['required', Rule::in(['available', 'limited', 'booked'])],
            'portfolio_ids' => ['sometimes', 'array'],
            'portfolio_ids.*' => ['integer', 'exists:portfolios,id'],
        ];
    }

    protected function passedValidation(): void
    {
        if (! $this->filled('role_title') && $this->filled('role')) {
            $this->merge(['role_title' => $this->input('role')]);
        }
    }
}
