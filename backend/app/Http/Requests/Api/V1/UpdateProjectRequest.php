<?php

namespace App\Http\Requests\Api\V1;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('project')) ?? false;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:160'],
            'summary' => ['sometimes', 'string', 'min:20', 'max:400'],
            'overview' => ['sometimes', 'string', 'max:8000'],
            'requirements' => ['sometimes', 'string', 'max:8000'],
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'category' => ['sometimes', 'string', 'exists:categories,slug'],
            'project_type' => ['sometimes', Rule::in(['feature', 'commercial', 'episodic', 'game', 'short'])],
            'budget_min' => ['sometimes', 'integer', 'min:1', 'max:'.Money::MAX_MAJOR],
            'budget_max' => ['sometimes', 'integer', 'min:1', 'max:'.Money::MAX_MAJOR],
            'deadline' => ['sometimes', 'nullable', 'date'],
            'shot_count' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'timeline' => ['sometimes', 'nullable', 'string', 'max:160'],
            'nda_required' => ['sometimes', 'boolean'],
            'skills' => ['sometimes', 'array'],
            'software' => ['sometimes', 'array'],
            'deliverables' => ['sometimes', 'array'],
            'experience_preference' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'production_details' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $min = $this->input('budget_min');
            $max = $this->input('budget_max');
            if ($min !== null && $max !== null && (int) $max < (int) $min) {
                $validator->errors()->add('budget_max', 'The maximum budget must be at least the minimum.');
            }
        });
    }
}
