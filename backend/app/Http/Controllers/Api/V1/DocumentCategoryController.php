<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDocumentCategoryRequest;
use App\Http\Requests\Api\V1\UpdateDocumentCategoryRequest;
use App\Models\DocumentCategory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

class DocumentCategoryController extends Controller
{
    public function index()
    {
        return response()->json(DocumentCategory::orderBy('title')->get(), 200);
    }

    public function store(StoreDocumentCategoryRequest $request)
    {
        $category = DocumentCategory::create($request->validated());

        return response()->json($category, 201);
    }

    public function update(UpdateDocumentCategoryRequest $request, DocumentCategory $category)
    {
        $category->update($request->validated());

        return response()->json($category->fresh(), 200);
    }

    public function destroy(Request $request, DocumentCategory $category)
    {
        if (!$request->user()?->isAdmin()) {
            throw new AuthorizationException();
        }

        $documentCount = $category->documents()->count();

        if ($documentCount > 0) {
            return response()->json([
                'message' => 'Category cannot be deleted because it is assigned to existing documents.',
            ], 409);
        }

        $category->delete();

        return response()->json([
            'message' => 'Category deleted successfully.',
        ], 200);
    }
}
