<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Email is required. Please enter your account email.',
            'email.string' => 'Email must be a valid text value.',
            'email.email' => 'Email format is invalid. Example: user@example.com',
            'email.max' => 'Email must not be longer than 255 characters.',

            'password.required' => 'Password is required. Please enter your password.',
            'password.string' => 'Password must be a valid text value.',
            'password.max' => 'Password must not be longer than 255 characters.',
        ];
    }
}
