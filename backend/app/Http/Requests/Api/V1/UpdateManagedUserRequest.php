<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateManagedUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $userParam = $this->route('managedUser');
        $userId = is_object($userParam) ? $userParam->id : $userParam;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'password' => ['sometimes', 'required', 'string', 'min:8', 'max:255', 'confirmed'],
            'role' => ['sometimes', 'required', 'string', 'in:admin,manager,employee'],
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
            $hasUpdatableField = collect(['name', 'email', 'password', 'role', 'department_id'])
                ->contains(fn(string $field): bool => $this->exists($field));

            if (!$hasUpdatableField) {
                $validator->errors()->add(
                    'request',
                    'No updatable fields were provided. Please include at least one field to update.'
                );
                return;
            }

            $role = $this->input('role', $this->route('managedUser')?->role);
            $departmentProvided = $this->exists('department_id');
            $departmentId = $departmentProvided
                ? $this->input('department_id')
                : $this->route('managedUser')?->department_id;

            if ($role === 'admin' && $departmentId) {
                $validator->errors()->add('department_id', 'Admin users cannot be assigned to a department.');
            }

            if (in_array($role, ['manager', 'employee'], true) && !$departmentId) {
                $validator->errors()->add('department_id', 'Department is required for manager and employee roles.');
            }
        });
    }
}
