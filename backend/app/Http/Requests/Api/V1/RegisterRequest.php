<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'account_type' => ['required', Rule::in([
                'freelancer', 'independent_team', 'vfx_studio', 'production_company',
                'team', 'studio', 'production',
            ])],
            'can_hire' => ['sometimes', 'boolean'],
            'can_provide_services' => ['sometimes', 'boolean'],
            'capabilities' => ['sometimes', 'array'],
            'capabilities.*' => [Rule::in(['hire', 'provide'])],
            'title' => ['nullable', 'string', 'max:160'],
            'location' => ['nullable', 'string', 'max:160'],
            'organization_name' => ['required_unless:account_type,freelancer', 'nullable', 'string', 'max:160'],
            'organization_location' => ['nullable', 'string', 'max:160'],
            'website' => ['nullable', 'url', 'max:255'],
            'about' => ['nullable', 'string', 'max:5000'],
            'discipline' => ['nullable', 'string', 'max:160'],
            'team_size' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
