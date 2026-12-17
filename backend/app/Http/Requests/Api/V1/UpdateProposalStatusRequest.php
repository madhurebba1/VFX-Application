<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProposalStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('updateStatus', $this->route('proposal')) ?? false;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['shortlisted', 'declined', 'withdrawn', 'accepted'])],
        ];
    }
}
