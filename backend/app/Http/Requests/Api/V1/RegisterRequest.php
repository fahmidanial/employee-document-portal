<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Name is required. Please provide the full name.',
            'name.string' => 'Name must be a valid text value.',
            'name.max' => 'Name must not be longer than 255 characters.',

            'email.required' => 'Email is required. Please provide an email address.',
            'email.string' => 'Email must be a valid text value.',
            'email.email' => 'Email format is invalid. Example: user@example.com',
            'email.max' => 'Email must not be longer than 255 characters.',
            'email.unique' => 'This email is already registered. Please log in or use another email.',

            'password.required' => 'Password is required.',
            'password.string' => 'Password must be a valid text value.',
            'password.min' => 'Password must be at least 8 characters long.',
            'password.max' => 'Password must not be longer than 255 characters.',
            'password.confirmed' => 'Password confirmation does not match.',

            'department_id.integer' => 'Department must be a valid numeric ID.',
            'department_id.exists' => 'Selected department was not found. Please choose a valid department.',
        ];
    }

    public function attributes(): array
    {
        return [
            'department_id' => 'department',
        ];
    }
}
