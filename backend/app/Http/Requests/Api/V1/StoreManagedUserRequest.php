<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreManagedUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
            'role' => ['required', 'string', 'in:admin,manager,employee'],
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
            'email.unique' => 'This email is already registered. Please use another email.',

            'password.required' => 'Password is required.',
            'password.string' => 'Password must be a valid text value.',
            'password.min' => 'Password must be at least 8 characters long.',
            'password.max' => 'Password must not be longer than 255 characters.',
            'password.confirmed' => 'Password confirmation does not match.',

            'role.required' => 'Role is required. Please select a role.',
            'role.string' => 'Role must be a valid text value.',
            'role.in' => 'Role must be one of: admin, manager, or employee.',

            'department_id.integer' => 'Department must be a valid numeric ID.',
            'department_id.exists' => 'Selected department was not found. Please choose a valid department.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $role = $this->input('role');
            $departmentId = $this->input('department_id');

            if ($role === 'admin' && $departmentId) {
                $validator->errors()->add('department_id', 'Admin users cannot be assigned to a department.');
            }

            if (in_array($role, ['manager', 'employee'], true) && !$departmentId) {
                $validator->errors()->add('department_id', 'Department is required for manager and employee roles.');
            }
        });
    }
}
