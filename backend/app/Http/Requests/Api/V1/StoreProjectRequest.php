<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', \App\Models\Project::class) ?? false;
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
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['required', 'string', 'min:20', 'max:400'],
            'overview' => ['required', 'string', 'max:8000'],
            'requirements' => ['required', 'string', 'max:8000'],
            'category_id' => ['required_without:category', 'nullable', 'integer', 'exists:categories,id'],
            'category' => ['required_without:category_id', 'nullable', 'string', 'exists:categories,slug'],
            'project_type' => ['required', Rule::in(['feature', 'commercial', 'episodic', 'game', 'short'])],
            'status' => ['sometimes', Rule::in(['draft', 'open'])],
            'budget_min' => ['required', 'integer', 'min:1', 'max:'.Money::MAX_MAJOR],
            'budget_max' => ['required', 'integer', 'min:1', 'max:'.Money::MAX_MAJOR],
            'currency' => ['sometimes', 'string', 'size:3', 'in:INR'],
            'deadline' => ['nullable', 'date'],
            'shot_count' => ['nullable', 'integer', 'min:1'],
            'timeline' => ['nullable', 'string', 'max:160'],
            'nda_required' => ['sometimes', 'boolean'],
            'skills' => ['sometimes', 'array'],
            'skills.*' => ['string', 'max:80'],
            'software' => ['sometimes', 'array'],
            'software.*' => ['string', 'max:80'],
            'deliverables' => ['sometimes', 'array'],
            'deliverables.*' => ['string', 'max:160'],
            'experience_preference' => ['nullable', 'string', 'max:2000'],
            'production_details' => ['nullable', 'string', 'max:5000'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->filled('budget_min') && $this->filled('budget_max')
                && (int) $this->input('budget_max') < (int) $this->input('budget_min')) {
                $validator->errors()->add('budget_max', 'The maximum budget must be at least the minimum.');
            }
        });
    }
}
