<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentActivity;
use App\Models\DocumentCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ArchiveExpiredDocumentsCommandTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private DocumentCategory $category;
    private User $uploader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->department = Department::create(['name' => 'Finance']);

        $this->category = DocumentCategory::create([
            'title' => 'Policy',
            'description' => 'Policy documents',
        ]);

        $this->uploader = User::factory()->create([
            'role' => 'manager',
            'department_id' => $this->department->id,
        ]);
    }

    public function test_command_archives_only_documents_expired_as_of_given_date(): void
    {
        $shouldArchive = $this->createDocument([
            'title' => 'Expired before as-of',
            'expires_at' => '2026-02-01',
            'is_archived' => false,
        ]);

        $stillActive = $this->createDocument([
            'title' => 'Expires after as-of',
            'expires_at' => '2026-02-20',
            'is_archived' => false,
        ]);

        $alreadyArchived = $this->createDocument([
            'title' => 'Already archived',
            'expires_at' => '2026-01-01',
            'is_archived' => true,
            'archived_at' => now()->subDays(5),
            'archived_reason' => 'manual',
        ]);

        $this->artisan('documents:auto-archive-expired', [
            '--as-of' => '2026-02-10',
            '--chunk' => 1,
        ])
            ->expectsOutputToContain('Archiving 1 expired document(s)...')
            ->expectsOutputToContain('Done. Archived 1 document(s).')
            ->assertExitCode(0);

        $this->assertDatabaseHas('documents', [
            'id' => $shouldArchive->id,
            'is_archived' => true,
            'archived_reason' => 'expired',
        ]);

        $this->assertDatabaseHas('documents', [
            'id' => $stillActive->id,
            'is_archived' => false,
            'archived_reason' => null,
        ]);

        $this->assertDatabaseHas('documents', [
            'id' => $alreadyArchived->id,
            'is_archived' => true,
            'archived_reason' => 'manual',
        ]);

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $shouldArchive->id,
            'action' => 'archived',
        ]);

        $this->assertDatabaseMissing('document_activities', [
            'document_id' => $stillActive->id,
            'action' => 'archived',
        ]);
    }

    public function test_dry_run_with_as_of_does_not_modify_documents(): void
    {
        $expiredDocument = $this->createDocument([
            'title' => 'Expired candidate',
            'expires_at' => '2026-02-01',
            'is_archived' => false,
        ]);

        $this->artisan('documents:auto-archive-expired', [
            '--as-of' => '2026-02-10',
            '--dry-run' => true,
        ])
            ->expectsOutputToContain('Dry run: 1 expired document(s) would be archived.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('documents', [
            'id' => $expiredDocument->id,
            'is_archived' => false,
            'archived_reason' => null,
        ]);

        $this->assertDatabaseMissing('document_activities', [
            'document_id' => $expiredDocument->id,
            'action' => 'archived',
        ]);
    }

    public function test_command_rejects_invalid_as_of_date_format(): void
    {
        $this->artisan('documents:auto-archive-expired', [
            '--as-of' => '10-02-2026',
        ])
            ->expectsOutputToContain('Invalid --as-of value. Expected format: YYYY-MM-DD.')
            ->assertExitCode(2);
    }

    private function createDocument(array $attributes = []): Document
    {
        $defaults = [
            'title' => 'Document ' . Str::uuid(),
            'description' => 'Test document description',
            'pdf_text_content' => null,
            'pdf_text_extracted_at' => null,
            'file_name' => 'document.pdf',
            'file_path' => 'documents/' . Str::uuid() . '.pdf',
            'file_type' => 'pdf',
            'file_size' => 1024,
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'uploaded_by' => $this->uploader->id,
            'access_level' => 'public',
            'expires_at' => null,
            'is_archived' => false,
            'archived_at' => null,
            'archived_reason' => null,
            'download_count' => 0,
        ];

        return Document::create(array_merge($defaults, $attributes));
    }
}
