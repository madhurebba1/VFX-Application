<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('message', $this->route('conversation')) ?? false;
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:1', 'max:5000'],
            'file' => ['nullable', 'file', 'max:'.(int) config('marketplace.upload_max_kb', 51200)],
        ];
    }
}
