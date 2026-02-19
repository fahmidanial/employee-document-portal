<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'category_id' => ['sometimes', 'integer', 'exists:document_categories,id'],
            'access_level' => ['sometimes', 'string', 'in:public,department,private'],
            'expires_at' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.string' => 'Document title must be a valid text value.',
            'title.max' => 'Document title must not be longer than 255 characters.',

            'description.string' => 'Description must be a valid text value.',

            'category_id.integer' => 'Category must be a valid numeric ID.',
            'category_id.exists' => 'Selected category was not found. Please choose a valid category.',

            'access_level.string' => 'Access level must be a valid text value.',
            'access_level.in' => 'Access level must be one of: public, department, or private.',

            'expires_at.date_format' => 'Expiry date must use YYYY-MM-DD format.',
            'expires_at.after_or_equal' => 'Expiry date must be today or a future date.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $updatableFields = ['title', 'description', 'category_id', 'access_level', 'expires_at'];

            $hasUpdatableField = collect($updatableFields)
                ->contains(fn(string $field): bool => $this->exists($field));

            if (!$hasUpdatableField) {
                $validator->errors()->add(
                    'request',
                    'No updatable fields were provided. Please include at least one of: title, description, category_id, access_level, or expires_at.'
                );
            }
        });
    }
}
