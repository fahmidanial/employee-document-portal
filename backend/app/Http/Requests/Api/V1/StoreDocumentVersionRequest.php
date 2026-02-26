<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreDocumentVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,docx,xlsx,jpg,jpeg,png'],
            'change_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'A file is required to upload a new version.',
            'file.file' => 'Uploaded file is invalid. Please upload a valid file.',
            'file.max' => 'File size must not exceed 10 MB.',
            'file.mimes' => 'File type is not supported. Allowed types: PDF, DOCX, XLSX, JPG, JPEG, PNG.',

            'change_notes.string' => 'Change notes must be valid text.',
            'change_notes.max' => 'Change notes must not exceed 2000 characters.',
        ];
    }
}
