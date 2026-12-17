<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class LiveKitTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'room' => ['required', 'string', 'max:120'],
            'assignment_id' => ['required_without:conversation_id', 'nullable', 'integer', 'exists:assignments,id'],
            'conversation_id' => ['required_without:assignment_id', 'nullable', 'integer', 'exists:conversations,id'],
        ];
    }
}
