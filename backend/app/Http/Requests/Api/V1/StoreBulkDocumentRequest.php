<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreBulkDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $departmentRules = ['required', 'integer', 'exists:departments,id'];

        if ($this->user()?->department_id) {
            $departmentRules = ['nullable', 'integer', 'exists:departments,id'];
        }

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category_id' => ['required', 'integer', 'exists:document_categories,id'],
            'access_level' => ['required', 'string', 'in:public,department,private'],
            'expires_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'department_id' => $departmentRules,
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['required', 'file', 'max:10240', 'mimes:pdf,docx,xlsx,jpg,jpeg,png'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Document title is required.',
            'title.string' => 'Document title must be a valid text value.',
            'title.max' => 'Document title must not be longer than 255 characters.',

            'description.string' => 'Description must be a valid text value.',

            'category_id.required' => 'Category is required. Please select a category.',
            'category_id.integer' => 'Category must be a valid numeric ID.',
            'category_id.exists' => 'Selected category was not found. Please choose a valid category.',

            'access_level.required' => 'Access level is required. Please choose one.',
            'access_level.string' => 'Access level must be a valid text value.',
            'access_level.in' => 'Access level must be one of: public, department, or private.',

            'expires_at.date_format' => 'Expiry date must use YYYY-MM-DD format.',
            'expires_at.after_or_equal' => 'Expiry date must be today or a future date.',

            'department_id.required' => 'Department is required for your account. Please select a department.',
            'department_id.integer' => 'Department must be a valid numeric ID.',
            'department_id.exists' => 'Selected department was not found. Please choose a valid department.',

            'files.required' => 'At least one file is required for bulk upload.',
            'files.array' => 'Files must be provided as a list.',
            'files.min' => 'Please select at least one file.',
            'files.max' => 'You can upload up to 10 files in one batch.',
            'files.*.required' => 'Each file entry is required.',
            'files.*.file' => 'One of the uploaded entries is not a valid file.',
            'files.*.max' => 'Each file size must not exceed 10 MB.',
            'files.*.mimes' => 'One of the files has an unsupported type. Allowed types: PDF, DOCX, XLSX, JPG, JPEG, PNG.',
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'title',
            'category_id' => 'category',
            'department_id' => 'department',
            'access_level' => 'access level',
            'expires_at' => 'expiry date',
            'files' => 'files',
        ];
    }
}
