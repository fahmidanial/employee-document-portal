<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\DocumentIndexRequest;
use App\Http\Requests\Api\V1\StoreDocumentRequest;
use App\Http\Requests\Api\V1\UpdateDocumentRequest;
use App\Models\Document;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    public function index(DocumentIndexRequest $request)
    {
        $validated = $request->validated();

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

        if (array_key_exists('category_id', $validated)) {
            $query->where('category_id', $validated['category_id']);
        }

        if (array_key_exists('department_id', $validated)) {
            $query->where('department_id', $validated['department_id']);
        }

        if (array_key_exists('search', $validated)) {
            $search = mb_strtolower($validated['search']);
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(title) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(description) LIKE ?', ["%{$search}%"]);
            });
        }

        // Return Result (Paginated or All)
        $perPage = $validated['per_page'] ?? 10;

        if ($perPage === 'all') {
            return response()->json($query->with(['category', 'department', 'uploader'])->get(), 200);
        }

        return response()->json($query->with(['category', 'department', 'uploader'])->paginate((int) $perPage), 200);
    }

    public function store(StoreDocumentRequest $request)
    {
        Gate::authorize('create', Document::class);

        $validated = $request->validated();

        $deptId = $request->user()->department_id;

        // If Admin (or user with no dept) provides a department_id, use it.
        // Validation above ensures that if they have no dept, they MUST provide one.
        if (array_key_exists('department_id', $validated) && $validated['department_id']) {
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
        return response()->json($document->load(['category', 'department', 'uploader']), 200);
    }

    public function update(UpdateDocumentRequest $request, Document $document)
    {
        Gate::authorize('update', $document);

        $validated = $request->validated();

        $document->update($validated);

        return response()->json($document->fresh(['category', 'department', 'uploader']), 200);
    }

    public function destroy(Document $document)
    {
        Gate::authorize('delete', $document);

        if (Storage::disk('local')->exists($document->file_path)) {
            Storage::disk('local')->delete($document->file_path);
        }

        $document->delete();
        return response()->json(['message' => 'Document deleted successfully'], 200);
    }

    public function download(Document $document)
    {
        Gate::authorize('view', $document);

        $document->increment('download_count');

        if (!Storage::disk('local')->exists($document->file_path)) {
            return response()->json(['message' => 'File not found on server'], 404);
        }

        return response()->download(
            Storage::disk('local')->path($document->file_path),
            $document->file_name
        );
    }
}
