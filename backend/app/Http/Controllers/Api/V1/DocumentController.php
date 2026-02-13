<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DocumentController extends Controller
{
    public function index(Request $request)
    {
        $query = Document::query();

        $user = $request->user();

        if ($user->isAdmin()) {
        } elseif ($user->isManager()) {
            $query->where(function ($q) use ($user) {
                $q->where('access_level', 'public')
                    ->orWhere('department_id', $user->department_id);
            });
        } else {
            $query->where('access_level', 'public');
        }

        if ($request->has('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->has('department_id')) {
            $query->where('department_id', $request->department_id);
        }

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'ilike', "%{$search}%")
                    ->orWhere('description', 'ilike', "%{$search}%");
            });
        }

        // Return Result (Paginated or All)
        $perPage = $request->input('per_page', 10);

        if ($perPage === 'all') {
            return response()->json($query->with(['category', 'department', 'uploader'])->get());
        }

        return response()->json($query->with(['category', 'department', 'uploader'])->paginate((int) $perPage));
    }

    public function store(Request $request)
    {
        Gate::authorize('create', Document::class);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'required|exists:document_categories,id',
            'access_level' => 'required|in:public,department,private',
            'department_id' => $request->user()->department_id ? 'nullable' : 'required|exists:departments,id',
            'file' => 'required|file|max:10240|mimes:pdf,docx,xlsx,jpg,jpeg,png',
        ]);

        $deptId = $request->user()->department_id;

        // If Admin (or user with no dept) provides a department_id, use it.
        // Validation above ensures that if they have no dept, they MUST provide one.
        if ($request->has('department_id')) {
            $deptId = $validated['department_id'];
        }

        $file = $request->file('file');
        $filePath = $file->store('documents', 'local');

        $document = Document::create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? '',
            'category_id' => $validated['category_id'],
            'department_id' => $deptId,
            'uploaded_by' => $request->user()->id,
            'access_level' => $validated['access_level'],
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $filePath,
            'file_type' => $file->getClientOriginalExtension(),
            'file_size' => $file->getSize(),
        ]);

        return response()->json($document->load(['category', 'department', 'uploader']), 201);
    }

    public function show(Document $document)
    {
        Gate::authorize('view', $document);
        return response()->json($document->load(['category', 'department', 'uploader']));
    }

    public function update(Request $request, Document $document)
    {
        Gate::authorize('update', $document);

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'sometimes|exists:document_categories,id',
            'access_level' => 'sometimes|in:public,department,private',
        ]);

        $document->update($validated);

        return response()->json($document);
    }

    public function destroy(Document $document)
    {
        Gate::authorize('delete', $document);

        if (\Illuminate\Support\Facades\Storage::disk('local')->exists($document->file_path)) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($document->file_path);
        }

        $document->delete();
        return response()->json(['message' => 'Document deleted successfully']);
    }

    public function download(Document $document)
    {
        Gate::authorize('view', $document);

        $document->increment('download_count');

        if (!\Illuminate\Support\Facades\Storage::disk('local')->exists($document->file_path)) {
            return response()->json(['message' => 'File not found on server'], 404);
        }

        return \Illuminate\Support\Facades\Storage::disk('local')->download($document->file_path, $document->file_name);
    }
}
