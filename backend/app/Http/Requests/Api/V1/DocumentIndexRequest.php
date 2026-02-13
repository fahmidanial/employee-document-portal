<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class DocumentIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category_id' => ['nullable', 'integer', 'exists:document_categories,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'regex:/^(all|[1-9][0-9]*)$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'category_id.integer' => 'Category must be a valid numeric ID.',
            'category_id.exists' => 'Selected category was not found. Please choose a valid category.',

            'department_id.integer' => 'Department must be a valid numeric ID.',
            'department_id.exists' => 'Selected department was not found. Please choose a valid department.',

            'search.string' => 'Search keyword must be a valid text value.',
            'search.max' => 'Search keyword must not be longer than 255 characters.',

            'per_page.regex' => 'per_page must be a positive number (for example: 10) or the word "all".',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('search') && is_string($this->input('search'))) {
            $this->merge([
                'search' => trim($this->input('search')),
            ]);
        }

        if ($this->has('per_page') && is_string($this->input('per_page'))) {
            $this->merge([
                'per_page' => strtolower(trim($this->input('per_page'))),
            ]);
        }
    }
}
