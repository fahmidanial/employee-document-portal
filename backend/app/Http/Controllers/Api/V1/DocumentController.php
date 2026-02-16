<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreBulkDocumentRequest;
use App\Http\Requests\Api\V1\DocumentIndexRequest;
use App\Http\Requests\Api\V1\StoreDocumentRequest;
use App\Http\Requests\Api\V1\UpdateDocumentRequest;
use App\Models\Document;
use App\Models\DocumentActivity;
use App\Services\PdfTextExtractor;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    public function __construct(
        private readonly PdfTextExtractor $pdfTextExtractor,
    ) {
    }

    public function index(DocumentIndexRequest $request)
    {
        $validated = $request->validated();

        $user = $request->user();
        $query = Document::query()->visibleTo($user);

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
                    ->orWhereRaw('LOWER(description) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(pdf_text_content) LIKE ?', ["%{$search}%"]);
            });
        }

        if (array_key_exists('uploaded_from', $validated)) {
            $query->whereDate('created_at', '>=', $validated['uploaded_from']);
        }

        if (array_key_exists('uploaded_to', $validated)) {
            $query->whereDate('created_at', '<=', $validated['uploaded_to']);
        }

        $sortableColumns = [
            'name' => 'title',
            'date' => 'created_at',
            'downloads' => 'download_count',
            'size' => 'file_size',
        ];

        $sortBy = $validated['sort_by'] ?? 'date';
        $sortDir = $validated['sort_dir'] ?? 'desc';
        $sortColumn = $sortableColumns[$sortBy] ?? 'created_at';

        $query->orderBy($sortColumn, $sortDir)->orderBy('id', 'desc');

        // Return Result (Paginated or All)
        $perPage = $validated['per_page'] ?? 20;

        if ($perPage === 'all') {
            return response()->json($query->with(['category', 'department', 'uploader'])->get(), 200);
        }

        $perPageValue = min(max((int) $perPage, 1), 100);

        return response()->json($query->with(['category', 'department', 'uploader'])->paginate($perPageValue), 200);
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
        $pdfIndexPayload = $this->extractPdfIndexPayload($file, $filePath);

        $document = Document::create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? '',
            'pdf_text_content' => $pdfIndexPayload['pdf_text_content'],
            'pdf_text_extracted_at' => $pdfIndexPayload['pdf_text_extracted_at'],
            'category_id' => $validated['category_id'],
            'department_id' => $deptId,
            'uploaded_by' => $request->user()->id,
            'access_level' => $validated['access_level'],
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $filePath,
            'file_type' => $file->getClientOriginalExtension(),
            'file_size' => $file->getSize(),
        ]);

        $this->logActivity($request, $document, 'uploaded', [
            'title' => $document->title,
            'file_name' => $document->file_name,
        ]);

        return response()->json($document->load(['category', 'department', 'uploader']), 201);
    }

    public function bulkStore(StoreBulkDocumentRequest $request)
    {
        Gate::authorize('create', Document::class);

        $validated = $request->validated();

        $deptId = $request->user()->department_id;

        if (array_key_exists('department_id', $validated) && $validated['department_id']) {
            $deptId = $validated['department_id'];
        }

        /** @var UploadedFile[] $files */
        $files = $request->file('files', []);
        $storedPaths = [];

        try {
            $createdDocuments = DB::transaction(function () use ($request, $validated, $deptId, $files, &$storedPaths) {
                $created = [];

                foreach ($files as $file) {
                    $filePath = $file->store('documents', 'local');
                    $storedPaths[] = $filePath;
                    $pdfIndexPayload = $this->extractPdfIndexPayload($file, $filePath);

                    $document = Document::create([
                        'title' => $validated['title'],
                        'description' => $validated['description'] ?? '',
                        'pdf_text_content' => $pdfIndexPayload['pdf_text_content'],
                        'pdf_text_extracted_at' => $pdfIndexPayload['pdf_text_extracted_at'],
                        'category_id' => $validated['category_id'],
                        'department_id' => $deptId,
                        'uploaded_by' => $request->user()->id,
                        'access_level' => $validated['access_level'],
                        'file_name' => $file->getClientOriginalName(),
                        'file_path' => $filePath,
                        'file_type' => $file->getClientOriginalExtension(),
                        'file_size' => $file->getSize(),
                    ]);

                    $this->logActivity($request, $document, 'uploaded', [
                        'title' => $document->title,
                        'file_name' => $document->file_name,
                    ]);

                    $created[] = $document;
                }

                return collect($created)->map(fn(Document $doc) => $doc->load(['category', 'department', 'uploader']))->all();
            });
        } catch (\Throwable $exception) {
            foreach ($storedPaths as $path) {
                if (Storage::disk('local')->exists($path)) {
                    Storage::disk('local')->delete($path);
                }
            }

            throw $exception;
        }

        return response()->json([
            'message' => count($createdDocuments) . ' documents uploaded successfully.',
            'count' => count($createdDocuments),
            'documents' => $createdDocuments,
        ], 201);
    }

    public function show(Request $request, Document $document)
    {
        Gate::authorize('view', $document);

        $this->logViewedActivity($request, $document);

        return response()->json($document->load(['category', 'department', 'uploader']), 200);
    }

    public function update(UpdateDocumentRequest $request, Document $document)
    {
        Gate::authorize('update', $document);

        $validated = $request->validated();
        $changedFields = array_keys($validated);

        $document->update($validated);

        $this->logActivity($request, $document, 'updated', [
            'title' => $document->title,
            'changed_fields' => $changedFields,
        ]);

        return response()->json($document->fresh(['category', 'department', 'uploader']), 200);
    }

    public function destroy(Request $request, Document $document)
    {
        Gate::authorize('delete', $document);

        $this->logActivity($request, $document, 'deleted', [
            'document_id' => $document->id,
            'title' => $document->title,
            'file_name' => $document->file_name,
        ]);

        if (Storage::disk('local')->exists($document->file_path)) {
            Storage::disk('local')->delete($document->file_path);
        }

        $document->delete();
        return response()->json(['message' => 'Document deleted successfully'], 200);
    }

    public function download(Request $request, Document $document)
    {
        Gate::authorize('view', $document);

        if (!Storage::disk('local')->exists($document->file_path)) {
            return response()->json(['message' => 'File not found on server'], 404);
        }

        $document->increment('download_count');

        $this->logActivity($request, $document, 'downloaded', [
            'title' => $document->title,
            'file_name' => $document->file_name,
        ]);

        return response()->download(
            Storage::disk('local')->path($document->file_path),
            $document->file_name
        );
    }

    public function preview(Document $document)
    {
        Gate::authorize('view', $document);

        if (!Storage::disk('local')->exists($document->file_path)) {
            return response()->json(['message' => 'File not found on server'], 404);
        }

        $mimeType = $this->resolveMimeType($document->file_type);
        $safeFileName = str_replace('"', '', $document->file_name);

        return response()->file(
            Storage::disk('local')->path($document->file_path),
            [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline; filename="' . $safeFileName . '"',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    private function logActivity(Request $request, Document $document, string $action, array $metadata = []): void
    {
        DocumentActivity::create([
            'user_id' => $request->user()?->id,
            'document_id' => $document->id,
            'action' => $action,
            'metadata' => $metadata,
        ]);
    }

    private function logViewedActivity(Request $request, Document $document): void
    {
        $userId = $request->user()?->id;

        if (!$userId) {
            return;
        }

        $hasRecentViewedActivity = DocumentActivity::query()
            ->where('user_id', $userId)
            ->where('document_id', $document->id)
            ->where('action', 'viewed')
            ->where('created_at', '>=', now()->subSeconds(2))
            ->exists();

        if ($hasRecentViewedActivity) {
            return;
        }

        $this->logActivity($request, $document, 'viewed', [
            'title' => $document->title,
            'file_name' => $document->file_name,
        ]);
    }

    private function resolveMimeType(string $fileType): string
    {
        return match (mb_strtolower($fileType)) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            default => 'application/octet-stream',
        };
    }

    private function extractPdfIndexPayload(UploadedFile $file, string $relativePath): array
    {
        $isPdf = mb_strtolower($file->getClientOriginalExtension()) === 'pdf';
        $extractedAt = now();

        if (!$isPdf) {
            return [
                'pdf_text_content' => null,
                'pdf_text_extracted_at' => null,
            ];
        }

        $absolutePath = Storage::disk('local')->path($relativePath);
        $pdfTextContent = $this->pdfTextExtractor->extractFromPath($absolutePath);

        return [
            'pdf_text_content' => $pdfTextContent,
            'pdf_text_extracted_at' => $extractedAt,
        ];
    }
}
