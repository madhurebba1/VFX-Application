<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', [\App\Models\Proposal::class, $this->route('project')]) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('currency')) {
            $this->merge([
                'currency' => strtoupper((string) $this->input('currency')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'role_title' => ['required_without:role', 'nullable', 'string', 'max:160'],
            'role' => ['required_without:role_title', 'nullable', 'string', 'max:160'],
            'letter' => ['required', 'string', 'min:20', 'max:5000'],
            'rate' => ['nullable', 'string', 'max:120'],
            'estimated_cost' => ['required', 'integer', 'min:1', 'max:'.Money::MAX_MAJOR],
            'currency' => ['sometimes', 'string', 'size:3', 'in:INR'],
            'estimated_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'availability' => ['required', Rule::in(['available', 'limited', 'booked'])],
            'organization_id' => ['sometimes', 'nullable', 'integer', 'exists:organizations,id'],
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
