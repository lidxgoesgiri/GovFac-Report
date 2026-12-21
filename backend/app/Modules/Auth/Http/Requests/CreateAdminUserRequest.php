<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Models\User;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateAdminUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'role' => ['required', 'string', Rule::in([UserRole::Admin->value, UserRole::Government->value])],
            'position' => ['nullable', 'required_if:role,'.UserRole::Government->value, 'string', 'max:255'],
            'agency' => ['nullable', 'required_if:role,'.UserRole::Government->value, 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'Email ini sudah terdaftar.',
            'email.email' => 'Format email tidak valid.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if (is_string($this->input('email'))) {
            $merged['email'] = mb_strtolower(trim($this->input('email')));
        }

        foreach (['name', 'position', 'agency'] as $field) {
            if (is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $merged[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }
}
