<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreBulkDocumentRequest;
use App\Http\Requests\Api\V1\DocumentIndexRequest;
use App\Http\Requests\Api\V1\RejectDocumentRequest;
use App\Http\Requests\Api\V1\StoreDocumentRequest;
use App\Http\Requests\Api\V1\StoreDocumentVersionRequest;
use App\Http\Requests\Api\V1\UpdateDocumentRequest;
use App\Models\Document;
use App\Models\DocumentActivity;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Services\PdfTextExtractor;
use Illuminate\Database\Eloquent\Builder;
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
        $archivedFilter = $validated['archived'] ?? 'no';
        $includeArchived = $user->isAdmin() && in_array($archivedFilter, ['all', 'yes'], true);

        $query = Document::query()->visibleTo($user, $includeArchived);

        if ($archivedFilter === 'yes') {
            $query->where('is_archived', true);
        } elseif ($archivedFilter === 'no') {
            $query->where(function (Builder $expiryQuery): void {
                $expiryQuery
                    ->whereNull('expires_at')
                    ->orWhereDate('expires_at', '>=', now()->toDateString());
            });
        }

        if (array_key_exists('category_id', $validated)) {
            $query->where('category_id', $validated['category_id']);
        }

        if (array_key_exists('department_id', $validated)) {
            $query->where('department_id', $validated['department_id']);
        }

        if (array_key_exists('approval_status', $validated) && $validated['approval_status'] !== 'all') {
            $query->where('approval_status', $validated['approval_status']);
        }

        if (array_key_exists('search', $validated)) {
            $search = mb_strtolower($validated['search']);
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(title) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(description) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(pdf_text_content) LIKE ?', ["%{$search}%"])
                    ->orWhereHas('versions', function ($versionQuery) use ($search): void {
                        $versionQuery->whereRaw('LOWER(pdf_text_content) LIKE ?', ["%{$search}%"]);
                    });
            });
        }

        if (array_key_exists('uploaded_from', $validated)) {
            $query->whereDate('created_at', '>=', $validated['uploaded_from']);
        }

        if (array_key_exists('uploaded_to', $validated)) {
            $query->whereDate('created_at', '<=', $validated['uploaded_to']);
        }

        if (array_key_exists('expires_from', $validated)) {
            $query->whereDate('expires_at', '>=', $validated['expires_from']);
        }

        if (array_key_exists('expires_to', $validated)) {
            $query->whereDate('expires_at', '<=', $validated['expires_to']);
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
            return response()->json(
                $query->with([
                    'category',
                    'department',
                    'uploader',
                    'latestVersion',
                    'approvedBy:id,name,email',
                    'rejectedBy:id,name,email',
                ])->get(),
                200
            );
        }

        $perPageValue = min(max((int) $perPage, 1), 100);

        return response()->json(
            $query->with([
                'category',
                'department',
                'uploader',
                'latestVersion',
                'approvedBy:id,name,email',
                'rejectedBy:id,name,email',
            ])->paginate($perPageValue),
            200
        );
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

        $document = Document::create(array_merge([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? '',
            'pdf_text_content' => $pdfIndexPayload['pdf_text_content'],
            'pdf_text_extracted_at' => $pdfIndexPayload['pdf_text_extracted_at'],
            'category_id' => $validated['category_id'],
            'department_id' => $deptId,
            'uploaded_by' => $request->user()->id,
            'access_level' => $validated['access_level'],
            'expires_at' => $validated['expires_at'] ?? null,
            'is_archived' => false,
            'archived_at' => null,
            'archived_reason' => null,
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $filePath,
            'file_type' => $file->getClientOriginalExtension(),
            'file_size' => $file->getSize(),
        ], $this->resolveInitialApprovalAttributes($request->user())));

        $this->logActivity($request, $document, 'uploaded', [
            'title' => $document->title,
            'file_name' => $document->file_name,
            'approval_status' => $document->approval_status,
        ]);

        if ($document->isPendingApproval()) {
            $this->logActivity($request, $document, 'submitted_for_approval', [
                'title' => $document->title,
                'file_name' => $document->file_name,
            ]);
        }

        return response()->json($document->load([
            'category',
            'department',
            'uploader',
            'latestVersion',
            'approvedBy:id,name,email',
            'rejectedBy:id,name,email',
        ]), 201);
    }

    public function bulkStore(StoreBulkDocumentRequest $request)
    {
        Gate::authorize('create', Document::class);

        $validated = $request->validated();

        $deptId = $request->user()->department_id;

        if (array_key_exists('department_id', $validated) && $validated['department_id']) {
            $deptId = $validated['department_id'];
        }

        $initialApprovalAttributes = $this->resolveInitialApprovalAttributes($request->user());

        /** @var UploadedFile[] $files */
        $files = $request->file('files', []);
        $storedPaths = [];

        try {
            $createdDocuments = DB::transaction(function () use ($request, $validated, $deptId, $files, $initialApprovalAttributes, &$storedPaths) {
                $created = [];

                foreach ($files as $file) {
                    $filePath = $file->store('documents', 'local');
                    $storedPaths[] = $filePath;
                    $pdfIndexPayload = $this->extractPdfIndexPayload($file, $filePath);

                    $document = Document::create(array_merge([
                        'title' => $validated['title'],
                        'description' => $validated['description'] ?? '',
                        'pdf_text_content' => $pdfIndexPayload['pdf_text_content'],
                        'pdf_text_extracted_at' => $pdfIndexPayload['pdf_text_extracted_at'],
                        'category_id' => $validated['category_id'],
                        'department_id' => $deptId,
                        'uploaded_by' => $request->user()->id,
                        'access_level' => $validated['access_level'],
                        'expires_at' => $validated['expires_at'] ?? null,
                        'is_archived' => false,
                        'archived_at' => null,
                        'archived_reason' => null,
                        'file_name' => $file->getClientOriginalName(),
                        'file_path' => $filePath,
                        'file_type' => $file->getClientOriginalExtension(),
                        'file_size' => $file->getSize(),
                    ], $initialApprovalAttributes));

                    $this->logActivity($request, $document, 'uploaded', [
                        'title' => $document->title,
                        'file_name' => $document->file_name,
                        'approval_status' => $document->approval_status,
                    ]);

                    if ($document->isPendingApproval()) {
                        $this->logActivity($request, $document, 'submitted_for_approval', [
                            'title' => $document->title,
                            'file_name' => $document->file_name,
                        ]);
                    }

                    $created[] = $document;
                }

                return collect($created)->map(fn(Document $doc) => $doc->load([
                    'category',
                    'department',
                    'uploader',
                    'latestVersion',
                    'approvedBy:id,name,email',
                    'rejectedBy:id,name,email',
                ]))->all();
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
        $this->archiveDocumentIfExpired($document);

        if ($document->is_archived && !$request->user()?->isAdmin()) {
            return response()->json(['message' => 'The requested resource was not found.'], 404);
        }

        Gate::authorize('view', $document);

        $this->logViewedActivity($request, $document);

        return response()->json(
            $document->load([
                'category',
                'department',
                'uploader',
                'latestVersion',
                'approvedBy:id,name,email',
                'rejectedBy:id,name,email',
                'versions' => fn($query) => $query->with('uploader'),
            ]),
            200
        );
    }

    public function update(UpdateDocumentRequest $request, Document $document)
    {
        $this->archiveDocumentIfExpired($document);

        if ($document->is_archived) {
            return response()->json(['message' => 'Archived documents cannot be modified.'], 422);
        }

        Gate::authorize('update', $document);

        $validated = $request->validated();

        $changedFields = array_keys($validated);

        $approvalStatusBeforeUpdate = $document->approval_status;

        $document->update($validated);

        $this->applyApprovalStatusAfterContentChange($document, $request->user());
        $document->save();

        $this->logActivity($request, $document, 'updated', [
            'title' => $document->title,
            'changed_fields' => $changedFields,
            'approval_status' => $document->approval_status,
        ]);

        if ($approvalStatusBeforeUpdate !== $document->approval_status && $document->isPendingApproval()) {
            $this->logActivity($request, $document, 'submitted_for_approval', [
                'title' => $document->title,
                'source' => 'metadata_update',
            ]);
        }

        return response()->json($document->fresh([
            'category',
            'department',
            'uploader',
            'latestVersion',
            'approvedBy:id,name,email',
            'rejectedBy:id,name,email',
        ]), 200);
    }

    public function approve(Request $request, Document $document)
    {
        $this->archiveDocumentIfExpired($document);

        if ($document->is_archived) {
            return response()->json(['message' => 'Archived documents cannot be approved.'], 422);
        }

        Gate::authorize('approve', $document);

        if ($document->isApproved()) {
            return response()->json(['message' => 'This document is already approved.'], 422);
        }

        $document->forceFill([
            'approval_status' => Document::APPROVAL_APPROVED,
            'approved_by' => $request->user()?->id,
            'approved_at' => now(),
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
        ])->save();

        $this->logActivity($request, $document, 'approved', [
            'title' => $document->title,
            'approved_by' => $request->user()?->id,
        ]);

        return response()->json([
            'message' => 'Document approved successfully.',
            'document' => $document->fresh([
                'category',
                'department',
                'uploader',
                'latestVersion',
                'approvedBy:id,name,email',
                'rejectedBy:id,name,email',
            ]),
        ], 200);
    }

    public function reject(RejectDocumentRequest $request, Document $document)
    {
        $this->archiveDocumentIfExpired($document);

        if ($document->is_archived) {
            return response()->json(['message' => 'Archived documents cannot be rejected.'], 422);
        }

        Gate::authorize('reject', $document);

        if ($document->isRejected()) {
            return response()->json(['message' => 'This document is already rejected.'], 422);
        }

        $validated = $request->validated();

        $document->forceFill([
            'approval_status' => Document::APPROVAL_REJECTED,
            'approved_by' => null,
            'approved_at' => null,
            'rejected_by' => $request->user()?->id,
            'rejected_at' => now(),
            'rejection_reason' => $validated['reason'],
        ])->save();

        $this->logActivity($request, $document, 'rejected', [
            'title' => $document->title,
            'rejected_by' => $request->user()?->id,
            'reason' => $validated['reason'],
        ]);

        return response()->json([
            'message' => 'Document rejected successfully.',
            'document' => $document->fresh([
                'category',
                'department',
                'uploader',
                'latestVersion',
                'approvedBy:id,name,email',
                'rejectedBy:id,name,email',
            ]),
        ], 200);
    }

    public function destroy(Request $request, Document $document)
    {
        Gate::authorize('delete', $document);

        $this->logActivity($request, $document, 'deleted', [
            'document_id' => $document->id,
            'title' => $document->title,
            'file_name' => $document->file_name,
        ]);

        $allPaths = $document->versions()
            ->pluck('file_path')
            ->push($document->file_path)
            ->filter()
            ->unique()
            ->values();

        foreach ($allPaths as $path) {
            if (Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }
        }

        $document->delete();
        return response()->json(['message' => 'Document deleted successfully'], 200);
    }

    public function download(Request $request, Document $document)
    {
        $this->archiveDocumentIfExpired($document);

        if ($document->is_archived) {
            return response()->json(['message' => 'This document has been archived and is no longer accessible.'], 410);
        }

        Gate::authorize('view', $document);

        $latestVersion = $document->latestVersion;

        if (!$latestVersion) {
            return response()->json(['message' => 'No document versions found.'], 404);
        }

        if (!Storage::disk('local')->exists($latestVersion->file_path)) {
            return response()->json(['message' => 'File not found on server'], 404);
        }

        $document->increment('download_count');

        $this->logActivity($request, $document, 'downloaded', [
            'title' => $document->title,
            'file_name' => $latestVersion->file_name,
            'version_number' => $latestVersion->version_number,
        ]);

        return response()->download(
            Storage::disk('local')->path($latestVersion->file_path),
            $latestVersion->file_name
        );
    }

    public function downloadVersion(Request $request, Document $document, DocumentVersion $version)
    {
        $this->archiveDocumentIfExpired($document);

        if ($document->is_archived) {
            return response()->json(['message' => 'This document has been archived and is no longer accessible.'], 410);
        }

        Gate::authorize('view', $document);

        if ($version->document_id !== $document->id) {
            return response()->json(['message' => 'Document version not found for this document.'], 404);
        }

        if (!Storage::disk('local')->exists($version->file_path)) {
            return response()->json(['message' => 'File not found on server'], 404);
        }

        $document->increment('download_count');

        $this->logActivity($request, $document, 'downloaded', [
            'title' => $document->title,
            'file_name' => $version->file_name,
            'version_number' => $version->version_number,
        ]);

        return response()->download(
            Storage::disk('local')->path($version->file_path),
            $version->file_name
        );
    }

    public function preview(Document $document)
    {
        $this->archiveDocumentIfExpired($document);

        if ($document->is_archived) {
            return response()->json(['message' => 'This document has been archived and is no longer accessible.'], 410);
        }

        Gate::authorize('view', $document);

        $latestVersion = $document->latestVersion;

        if (!$latestVersion) {
            return response()->json(['message' => 'No document versions found.'], 404);
        }

        return $this->inlinePreviewResponse($latestVersion);
    }

    public function previewVersion(Document $document, DocumentVersion $version)
    {
        $this->archiveDocumentIfExpired($document);

        if ($document->is_archived) {
            return response()->json(['message' => 'This document has been archived and is no longer accessible.'], 410);
        }

        Gate::authorize('view', $document);

        if ($version->document_id !== $document->id) {
            return response()->json(['message' => 'Document version not found for this document.'], 404);
        }

        return $this->inlinePreviewResponse($version);
    }

    public function storeVersion(StoreDocumentVersionRequest $request, Document $document)
    {
        $this->archiveDocumentIfExpired($document);

        if ($document->is_archived) {
            return response()->json(['message' => 'Archived documents cannot be modified.'], 422);
        }

        Gate::authorize('update', $document);

        $approvalStatusBeforeUpdate = $document->approval_status;

        $validated = $request->validated();
        $file = $request->file('file');
        $filePath = $file->store('documents', 'local');

        try {
            $version = DB::transaction(function () use ($request, $validated, $document, $file, $filePath) {
                $lockedDocument = Document::query()
                    ->whereKey($document->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $pdfIndexPayload = $this->extractPdfIndexPayload($file, $filePath);

                $currentMaxVersion = $lockedDocument->versions()->max('version_number') ?? 0;
                $nextVersionNumber = $currentMaxVersion + 1;

                $version = $lockedDocument->versions()->create([
                    'version_number' => $nextVersionNumber,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $filePath,
                    'file_type' => $file->getClientOriginalExtension(),
                    'file_size' => $file->getSize(),
                    'pdf_text_content' => $pdfIndexPayload['pdf_text_content'],
                    'pdf_text_extracted_at' => $pdfIndexPayload['pdf_text_extracted_at'],
                    'change_notes' => $validated['change_notes'] ?? null,
                    'uploaded_by' => $request->user()?->id,
                ]);

                $lockedDocument->forceFill([
                    'file_name' => $version->file_name,
                    'file_path' => $version->file_path,
                    'file_type' => $version->file_type,
                    'file_size' => $version->file_size,
                    'pdf_text_content' => $version->pdf_text_content,
                    'pdf_text_extracted_at' => $version->pdf_text_extracted_at,
                ]);

                $this->applyApprovalStatusAfterContentChange($lockedDocument, $request->user());

                $lockedDocument->save();

                return $version;
            });
        } catch (\Throwable $exception) {
            if (Storage::disk('local')->exists($filePath)) {
                Storage::disk('local')->delete($filePath);
            }

            throw $exception;
        }

        $this->logActivity($request, $document, 'version_uploaded', [
            'title' => $document->title,
            'version_number' => $version->version_number,
            'file_name' => $version->file_name,
            'change_notes' => $version->change_notes,
            'approval_status' => $document->fresh()->approval_status,
        ]);

        $updatedDocument = $document->fresh();

        if ($approvalStatusBeforeUpdate !== $updatedDocument?->approval_status && $updatedDocument?->isPendingApproval()) {
            $this->logActivity($request, $document, 'submitted_for_approval', [
                'title' => $document->title,
                'source' => 'version_upload',
                'version_number' => $version->version_number,
            ]);
        }

        return response()->json([
            'message' => 'Document version uploaded successfully.',
            'document' => $document->fresh([
                'category',
                'department',
                'uploader',
                'latestVersion',
                'approvedBy:id,name,email',
                'rejectedBy:id,name,email',
                'versions' => fn($query) => $query->with('uploader'),
            ]),
            'version' => $version->fresh('uploader'),
        ], 201);
    }

    public function destroyVersion(Request $request, Document $document, DocumentVersion $version)
    {
        $this->archiveDocumentIfExpired($document);

        if ($document->is_archived) {
            return response()->json(['message' => 'Archived documents cannot be modified.'], 422);
        }

        Gate::authorize('update', $document);

        if ($version->document_id !== $document->id) {
            return response()->json(['message' => 'Document version not found for this document.'], 404);
        }

        $latestVersion = $document->latestVersion;

        if ($latestVersion && $latestVersion->id === $version->id) {
            return response()->json([
                'message' => 'Latest version cannot be deleted. Upload a newer version first.',
            ], 422);
        }

        if ($document->versions()->count() <= 1) {
            return response()->json([
                'message' => 'At least one version must remain for this document.',
            ], 422);
        }

        $deletedVersionNumber = $version->version_number;
        $deletedFileName = $version->file_name;
        $deletedFilePath = $version->file_path;

        $version->delete();

        if ($deletedFilePath && Storage::disk('local')->exists($deletedFilePath)) {
            Storage::disk('local')->delete($deletedFilePath);
        }

        $this->logActivity($request, $document, 'version_deleted', [
            'title' => $document->title,
            'version_number' => $deletedVersionNumber,
            'file_name' => $deletedFileName,
        ]);

        return response()->json([
            'message' => 'Document version deleted successfully.',
            'document' => $document->fresh([
                'category',
                'department',
                'uploader',
                'latestVersion',
                'approvedBy:id,name,email',
                'rejectedBy:id,name,email',
                'versions' => fn($query) => $query->with('uploader'),
            ]),
        ], 200);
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

    private function archiveDocumentIfExpired(Document $document): void
    {
        if ($document->is_archived || !$document->expires_at) {
            return;
        }

        if ($document->expires_at->toDateString() >= now()->toDateString()) {
            return;
        }

        $document->forceFill([
            'is_archived' => true,
            'archived_at' => now(),
            'archived_reason' => 'expired',
        ])->save();

        DocumentActivity::create([
            'user_id' => null,
            'document_id' => $document->id,
            'action' => 'archived',
            'metadata' => [
                'title' => $document->title,
                'reason' => 'expired',
                'expires_at' => $document->expires_at->toDateString(),
                'archived_by' => 'system',
            ],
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

    private function resolveInitialApprovalAttributes(?User $actor): array
    {
        if ($actor?->isAdmin()) {
            return [
                'approval_status' => Document::APPROVAL_APPROVED,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'rejected_by' => null,
                'rejected_at' => null,
                'rejection_reason' => null,
            ];
        }

        return [
            'approval_status' => Document::APPROVAL_PENDING,
            'approved_by' => null,
            'approved_at' => null,
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
        ];
    }

    private function applyApprovalStatusAfterContentChange(Document $document, ?User $actor): void
    {
        if ($actor?->isAdmin()) {
            $document->forceFill([
                'approval_status' => Document::APPROVAL_APPROVED,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'rejected_by' => null,
                'rejected_at' => null,
                'rejection_reason' => null,
            ]);

            return;
        }

        $document->forceFill([
            'approval_status' => Document::APPROVAL_PENDING,
            'approved_by' => null,
            'approved_at' => null,
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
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

    private function inlinePreviewResponse(DocumentVersion $version)
    {
        if (!Storage::disk('local')->exists($version->file_path)) {
            return response()->json(['message' => 'File not found on server'], 404);
        }

        $mimeType = $this->resolveMimeType($version->file_type);
        $safeFileName = str_replace('"', '', $version->file_name);

        return response()->file(
            Storage::disk('local')->path($version->file_path),
            [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline; filename="' . $safeFileName . '"',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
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
