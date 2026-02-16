<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateDocumentCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $category = $this->route('category');
        $categoryId = is_object($category) ? $category->id : $category;

        return [
            'title' => [
                'sometimes',
                'string',
                'max:255',
                Rule::unique('document_categories', 'title')->ignore($categoryId),
            ],
            'description' => ['sometimes', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $updatableFields = ['title', 'description'];

            $hasUpdatableField = collect($updatableFields)
                ->contains(fn(string $field): bool => $this->exists($field));

            if (!$hasUpdatableField) {
                $validator->errors()->add(
                    'request',
                    'No updatable fields were provided. Please include at least one of: title or description.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Category title is required.',
            'title.string' => 'Category title must be a valid text value.',
            'title.max' => 'Category title must not be longer than 255 characters.',
            'title.unique' => 'Category title already exists. Please choose a different title.',

            'description.required' => 'Category description is required.',
            'description.string' => 'Category description must be a valid text value.',
        ];
    }
}
