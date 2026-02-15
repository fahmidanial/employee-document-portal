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
            'uploaded_from' => ['nullable', 'date_format:Y-m-d'],
            'uploaded_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:uploaded_from'],
            'per_page' => ['nullable', 'regex:/^(all|[1-9][0-9]*)$/'],
            'sort_by' => ['nullable', 'string', 'in:name,date,downloads,size'],
            'sort_dir' => ['nullable', 'string', 'in:asc,desc'],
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

            'uploaded_from.date_format' => 'Uploaded from date must use YYYY-MM-DD format.',

            'uploaded_to.date_format' => 'Uploaded to date must use YYYY-MM-DD format.',
            'uploaded_to.after_or_equal' => 'Uploaded to date must be on or after uploaded from date.',

            'per_page.regex' => 'per_page must be a positive number (for example: 10) or the word "all".',

            'sort_by.string' => 'Sort field must be a valid text value.',
            'sort_by.in' => 'Sort field must be one of: name, date, downloads, or size.',

            'sort_dir.string' => 'Sort direction must be a valid text value.',
            'sort_dir.in' => 'Sort direction must be either asc or desc.',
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

        if ($this->has('sort_by') && is_string($this->input('sort_by'))) {
            $this->merge([
                'sort_by' => strtolower(trim($this->input('sort_by'))),
            ]);
        }

        if ($this->has('sort_dir') && is_string($this->input('sort_dir'))) {
            $this->merge([
                'sort_dir' => strtolower(trim($this->input('sort_dir'))),
            ]);
        }

        if ($this->has('uploaded_from') && is_string($this->input('uploaded_from'))) {
            $this->merge([
                'uploaded_from' => trim($this->input('uploaded_from')),
            ]);
        }

        if ($this->has('uploaded_to') && is_string($this->input('uploaded_to'))) {
            $this->merge([
                'uploaded_to' => trim($this->input('uploaded_to')),
            ]);
        }
    }
}
