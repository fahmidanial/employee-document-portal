<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DocumentFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Department $departmentA;
    private Department $departmentB;
    private DocumentCategory $categoryA;
    private DocumentCategory $categoryB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->departmentA = Department::create(['name' => 'Finance']);
        $this->departmentB = Department::create(['name' => 'Human Resources']);

        $this->categoryA = DocumentCategory::create([
            'title' => 'Policy',
            'description' => 'Policy documents',
        ]);

        $this->categoryB = DocumentCategory::create([
            'title' => 'Guide',
            'description' => 'Guide documents',
        ]);
    }

    public function test_manager_can_upload_document(): void
    {
        Storage::fake('local');

        $manager = $this->createUser('manager', $this->departmentA->id);
        Sanctum::actingAs($manager);

        $response = $this->post('/api/v1/documents', [
            'title' => 'Team Policy',
            'description' => 'Policy for all team members.',
            'category_id' => $this->categoryA->id,
            'access_level' => 'public',
            'file' => UploadedFile::fake()->create('team-policy.pdf', 512, 'application/pdf'),
        ], [
            'Accept' => 'application/json',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('title', 'Team Policy')
            ->assertJsonPath('uploaded_by', $manager->id)
            ->assertJsonPath('department_id', $this->departmentA->id)
            ->assertJsonPath('approval_status', Document::APPROVAL_PENDING);

        $document = Document::where('title', 'Team Policy')->firstOrFail();

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'uploaded_by' => $manager->id,
            'department_id' => $this->departmentA->id,
            'access_level' => 'public',
            'approval_status' => Document::APPROVAL_PENDING,
        ]);

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'user_id' => $manager->id,
            'action' => 'uploaded',
        ]);

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'user_id' => $manager->id,
            'action' => 'submitted_for_approval',
        ]);

        $this->assertTrue(Storage::disk('local')->exists($document->file_path));
    }

    public function test_admin_upload_is_auto_approved(): void
    {
        Storage::fake('local');

        $admin = $this->createUser('admin');
        Sanctum::actingAs($admin);

        $response = $this->post('/api/v1/documents', [
            'title' => 'Published Policy',
            'description' => 'Immediate publish by admin',
            'category_id' => $this->categoryA->id,
            'department_id' => $this->departmentA->id,
            'access_level' => 'public',
            'file' => UploadedFile::fake()->create('published-policy.pdf', 256, 'application/pdf'),
        ], [
            'Accept' => 'application/json',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('approval_status', Document::APPROVAL_APPROVED);

        $document = Document::where('title', 'Published Policy')->firstOrFail();

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'approval_status' => Document::APPROVAL_APPROVED,
            'approved_by' => $admin->id,
        ]);

        $this->assertDatabaseMissing('document_activities', [
            'document_id' => $document->id,
            'action' => 'submitted_for_approval',
        ]);
    }

    public function test_uploaded_document_has_initial_version_record(): void
    {
        Storage::fake('local');

        $manager = $this->createUser('manager', $this->departmentA->id);
        Sanctum::actingAs($manager);

        $response = $this->post('/api/v1/documents', [
            'title' => 'Payroll Policy',
            'description' => 'Initial payroll policy draft',
            'category_id' => $this->categoryA->id,
            'access_level' => 'public',
            'file' => UploadedFile::fake()->create('payroll-policy-v1.pdf', 200, 'application/pdf'),
        ], [
            'Accept' => 'application/json',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('latest_version.version_number', 1);

        $document = Document::where('title', 'Payroll Policy')->firstOrFail();

        $this->assertDatabaseHas('document_versions', [
            'document_id' => $document->id,
            'version_number' => 1,
            'uploaded_by' => $manager->id,
            'change_notes' => 'Initial version',
        ]);
    }

    public function test_manager_can_bulk_upload_documents(): void
    {
        Storage::fake('local');

        $manager = $this->createUser('manager', $this->departmentA->id);
        Sanctum::actingAs($manager);

        $response = $this->post('/api/v1/documents/bulk', [
            'title' => 'Employee Onboarding Pack',
            'description' => 'Bulk upload batch',
            'category_id' => $this->categoryA->id,
            'access_level' => 'public',
            'files' => [
                UploadedFile::fake()->create('employee-handbook.pdf', 500, 'application/pdf'),
                UploadedFile::fake()->create('payroll-guide.docx', 400, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            ],
        ], [
            'Accept' => 'application/json',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('count', 2)
            ->assertJsonCount(2, 'documents');

        $this->assertDatabaseHas('documents', [
            'title' => 'Employee Onboarding Pack',
            'uploaded_by' => $manager->id,
            'department_id' => $this->departmentA->id,
            'file_name' => 'employee-handbook.pdf',
        ]);

        $this->assertDatabaseHas('documents', [
            'title' => 'Employee Onboarding Pack',
            'uploaded_by' => $manager->id,
            'department_id' => $this->departmentA->id,
            'file_name' => 'payroll-guide.docx',
        ]);

        $documents = Document::query()
            ->where('uploaded_by', $manager->id)
            ->whereIn('file_name', ['employee-handbook.pdf', 'payroll-guide.docx'])
            ->get();

        $this->assertCount(2, $documents);

        foreach ($documents as $document) {
            $this->assertTrue(Storage::disk('local')->exists($document->file_path));

            $this->assertSame(Document::APPROVAL_PENDING, $document->approval_status);

            $this->assertDatabaseHas('document_activities', [
                'document_id' => $document->id,
                'user_id' => $manager->id,
                'action' => 'uploaded',
            ]);

            $this->assertDatabaseHas('document_activities', [
                'document_id' => $document->id,
                'user_id' => $manager->id,
                'action' => 'submitted_for_approval',
            ]);
        }
    }

    public function test_admin_can_approve_pending_document(): void
    {
        $admin = $this->createUser('admin');

        $document = $this->createDocument([
            'approval_status' => Document::APPROVAL_PENDING,
            'approved_by' => null,
            'approved_at' => null,
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->patchJson('/api/v1/documents/' . $document->id . '/approve');

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Document approved successfully.')
            ->assertJsonPath('document.approval_status', Document::APPROVAL_APPROVED);

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'approval_status' => Document::APPROVAL_APPROVED,
            'approved_by' => $admin->id,
            'rejected_by' => null,
        ]);

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'user_id' => $admin->id,
            'action' => 'approved',
        ]);
    }

    public function test_admin_can_reject_document_with_reason(): void
    {
        $admin = $this->createUser('admin');

        $document = $this->createDocument([
            'approval_status' => Document::APPROVAL_PENDING,
            'approved_by' => null,
            'approved_at' => null,
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->patchJson('/api/v1/documents/' . $document->id . '/reject', [
            'reason' => 'Missing supporting attachment.',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Document rejected successfully.')
            ->assertJsonPath('document.approval_status', Document::APPROVAL_REJECTED)
            ->assertJsonPath('document.rejection_reason', 'Missing supporting attachment.');

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'approval_status' => Document::APPROVAL_REJECTED,
            'rejected_by' => $admin->id,
            'rejection_reason' => 'Missing supporting attachment.',
        ]);

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'user_id' => $admin->id,
            'action' => 'rejected',
        ]);
    }

    public function test_manager_cannot_approve_document(): void
    {
        $manager = $this->createUser('manager', $this->departmentA->id);

        $document = $this->createDocument([
            'approval_status' => Document::APPROVAL_PENDING,
            'uploaded_by' => $manager->id,
            'department_id' => $this->departmentA->id,
        ]);

        Sanctum::actingAs($manager);

        $response = $this->patchJson('/api/v1/documents/' . $document->id . '/approve');

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
    }

    public function test_document_index_supports_approval_status_filter(): void
    {
        $admin = $this->createUser('admin');

        $approved = $this->createDocument([
            'title' => 'Approved Doc',
            'approval_status' => Document::APPROVAL_APPROVED,
        ]);

        $pending = $this->createDocument([
            'title' => 'Pending Doc',
            'approval_status' => Document::APPROVAL_PENDING,
            'approved_by' => null,
            'approved_at' => null,
        ]);

        $rejected = $this->createDocument([
            'title' => 'Rejected Doc',
            'approval_status' => Document::APPROVAL_REJECTED,
            'rejected_by' => $admin->id,
            'rejected_at' => now(),
            'rejection_reason' => 'Incorrect template',
        ]);

        Sanctum::actingAs($admin);

        $pendingResponse = $this->getJson('/api/v1/documents?approval_status=pending&per_page=all');
        $pendingResponse->assertOk()->assertJsonCount(1);
        $this->assertSame([$pending->id], collect($pendingResponse->json())->pluck('id')->all());

        $approvedResponse = $this->getJson('/api/v1/documents?approval_status=approved&per_page=all');
        $approvedResponse->assertOk()->assertJsonCount(1);
        $this->assertSame([$approved->id], collect($approvedResponse->json())->pluck('id')->all());

        $rejectedResponse = $this->getJson('/api/v1/documents?approval_status=rejected&per_page=all');
        $rejectedResponse->assertOk()->assertJsonCount(1);
        $this->assertSame([$rejected->id], collect($rejectedResponse->json())->pluck('id')->all());
    }

    public function test_employee_cannot_bulk_upload_documents(): void
    {
        Storage::fake('local');

        $employee = $this->createUser('employee', $this->departmentA->id);
        Sanctum::actingAs($employee);

        $response = $this->post('/api/v1/documents/bulk', [
            'title' => 'Forbidden batch',
            'description' => 'Forbidden batch',
            'category_id' => $this->categoryA->id,
            'access_level' => 'public',
            'files' => [
                UploadedFile::fake()->create('forbidden-upload.pdf', 100, 'application/pdf'),
            ],
        ], [
            'Accept' => 'application/json',
        ]);

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');

        $this->assertDatabaseCount('documents', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_bulk_upload_validates_required_files_and_file_types(): void
    {
        Storage::fake('local');

        $manager = $this->createUser('manager', $this->departmentA->id);
        Sanctum::actingAs($manager);

        $missingTitleResponse = $this->post('/api/v1/documents/bulk', [
            'description' => 'Missing title',
            'category_id' => $this->categoryA->id,
            'access_level' => 'public',
            'files' => [
                UploadedFile::fake()->create('no-title.pdf', 100, 'application/pdf'),
            ],
        ], [
            'Accept' => 'application/json',
        ]);

        $missingTitleResponse
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title']);

        $missingFilesResponse = $this->postJson('/api/v1/documents/bulk', [
            'title' => 'Missing files batch',
            'description' => 'Missing files',
            'category_id' => $this->categoryA->id,
            'access_level' => 'public',
        ]);

        $missingFilesResponse
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['files']);

        $invalidTypeResponse = $this->post('/api/v1/documents/bulk', [
            'title' => 'Invalid type batch',
            'description' => 'Invalid type batch',
            'category_id' => $this->categoryA->id,
            'access_level' => 'public',
            'files' => [
                UploadedFile::fake()->create('malicious-script.exe', 120, 'application/octet-stream'),
            ],
        ], [
            'Accept' => 'application/json',
        ]);

        $invalidTypeResponse
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['files.0']);

        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('document_activities', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_manager_can_upload_document_with_expiry_date(): void
    {
        Storage::fake('local');

        $manager = $this->createUser('manager', $this->departmentA->id);
        Sanctum::actingAs($manager);

        $response = $this->post('/api/v1/documents', [
            'title' => 'Quarterly Compliance',
            'description' => 'Valid until quarter end',
            'category_id' => $this->categoryA->id,
            'access_level' => 'public',
            'expires_at' => now()->addDays(30)->toDateString(),
            'file' => UploadedFile::fake()->create('quarterly-compliance.pdf', 200, 'application/pdf'),
        ], [
            'Accept' => 'application/json',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('title', 'Quarterly Compliance')
            ->assertJsonPath('is_archived', false);

        $this->assertStringStartsWith(
            now()->addDays(30)->toDateString(),
            (string) $response->json('expires_at')
        );
    }

    public function test_document_store_rejects_past_expiry_date(): void
    {
        Storage::fake('local');

        $manager = $this->createUser('manager', $this->departmentA->id);
        Sanctum::actingAs($manager);

        $response = $this->post('/api/v1/documents', [
            'title' => 'Outdated Notice',
            'description' => 'Should fail validation',
            'category_id' => $this->categoryA->id,
            'access_level' => 'public',
            'expires_at' => now()->subDay()->toDateString(),
            'file' => UploadedFile::fake()->create('outdated-notice.pdf', 120, 'application/pdf'),
        ], [
            'Accept' => 'application/json',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['expires_at']);
    }

    public function test_manager_can_bulk_upload_documents_with_expiry_date(): void
    {
        Storage::fake('local');

        $manager = $this->createUser('manager', $this->departmentA->id);
        Sanctum::actingAs($manager);

        $expiryDate = now()->addDays(14)->toDateString();

        $response = $this->post('/api/v1/documents/bulk', [
            'title' => 'Temporary Circular',
            'description' => 'Bulk docs with expiry',
            'category_id' => $this->categoryA->id,
            'access_level' => 'public',
            'expires_at' => $expiryDate,
            'files' => [
                UploadedFile::fake()->create('temp-circular-1.pdf', 100, 'application/pdf'),
                UploadedFile::fake()->create('temp-circular-2.pdf', 100, 'application/pdf'),
            ],
        ], [
            'Accept' => 'application/json',
        ]);

        $response
            ->assertCreated();

        $this->assertStringStartsWith($expiryDate, (string) $response->json('documents.0.expires_at'));
        $this->assertStringStartsWith($expiryDate, (string) $response->json('documents.1.expires_at'));

        $this->assertDatabaseCount('documents', 2);
    }

    public function test_default_document_index_hides_expired_documents_even_before_archive_job_runs(): void
    {
        $employee = $this->createUser('employee', $this->departmentA->id);

        $expiredDocument = $this->createDocument([
            'title' => 'Expired Public Document',
            'access_level' => 'public',
            'expires_at' => now()->subDay()->toDateString(),
            'is_archived' => false,
            'archived_at' => null,
            'archived_reason' => null,
        ]);

        $activeDocument = $this->createDocument([
            'title' => 'Active Public Document',
            'access_level' => 'public',
            'expires_at' => now()->addDay()->toDateString(),
            'is_archived' => false,
        ]);

        Sanctum::actingAs($employee);

        $response = $this->getJson('/api/v1/documents?per_page=all');

        $response->assertOk()->assertJsonCount(1);

        $ids = collect($response->json())->pluck('id')->all();

        $this->assertSame([$activeDocument->id], $ids);
        $this->assertNotContains($expiredDocument->id, $ids);
    }

    public function test_downloading_expired_document_auto_archives_and_returns_gone(): void
    {
        Storage::fake('local');

        $employee = $this->createUser('employee', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Expired Download Doc',
            'access_level' => 'public',
            'expires_at' => now()->subDay()->toDateString(),
            'is_archived' => false,
            'archived_at' => null,
            'archived_reason' => null,
            'file_name' => 'expired-download-doc.pdf',
            'file_path' => 'documents/expired-download-doc.pdf',
        ]);

        Storage::disk('local')->put($document->file_path, 'expired-content');

        Sanctum::actingAs($employee);

        $response = $this->getJson('/api/v1/documents/' . $document->id . '/download');

        $response
            ->assertStatus(410)
            ->assertJsonPath('message', 'This document has been archived and is no longer accessible.');

        $document->refresh();

        $this->assertTrue($document->is_archived);
        $this->assertSame('expired', $document->archived_reason);
        $this->assertNotNull($document->archived_at);

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'action' => 'archived',
        ]);

        $this->assertDatabaseMissing('document_activities', [
            'document_id' => $document->id,
            'user_id' => $employee->id,
            'action' => 'downloaded',
        ]);
    }

    public function test_previewing_expired_document_auto_archives_and_returns_gone(): void
    {
        Storage::fake('local');

        $employee = $this->createUser('employee', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Expired Preview Doc',
            'access_level' => 'public',
            'expires_at' => now()->subDay()->toDateString(),
            'is_archived' => false,
            'archived_at' => null,
            'archived_reason' => null,
            'file_name' => 'expired-preview-doc.pdf',
            'file_path' => 'documents/expired-preview-doc.pdf',
        ]);

        Storage::disk('local')->put($document->file_path, 'expired-preview-content');

        Sanctum::actingAs($employee);

        $response = $this->getJson('/api/v1/documents/' . $document->id . '/preview');

        $response
            ->assertStatus(410)
            ->assertJsonPath('message', 'This document has been archived and is no longer accessible.');

        $document->refresh();

        $this->assertTrue($document->is_archived);
        $this->assertSame('expired', $document->archived_reason);
        $this->assertNotNull($document->archived_at);

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'action' => 'archived',
        ]);
    }

    public function test_employee_cannot_upload_document(): void
    {
        Storage::fake('local');

        $employee = $this->createUser('employee', $this->departmentA->id);
        Sanctum::actingAs($employee);

        $response = $this->post('/api/v1/documents', [
            'title' => 'Restricted Upload',
            'description' => 'Employees are not allowed to upload.',
            'category_id' => $this->categoryA->id,
            'access_level' => 'public',
            'file' => UploadedFile::fake()->create('restricted.pdf', 100, 'application/pdf'),
        ], [
            'Accept' => 'application/json',
        ]);

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');

        $this->assertDatabaseCount('documents', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_manager_can_upload_new_document_version(): void
    {
        Storage::fake('local');

        $manager = $this->createUser('manager', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Expense Guidelines',
            'uploaded_by' => $manager->id,
            'file_name' => 'expense-guidelines-v1.pdf',
            'file_path' => 'documents/expense-guidelines-v1.pdf',
            'file_type' => 'pdf',
            'pdf_text_content' => 'expense guidelines first release',
            'pdf_text_extracted_at' => now(),
        ]);

        Storage::disk('local')->put($document->file_path, 'version-1-content');

        Sanctum::actingAs($manager);

        $response = $this->post('/api/v1/documents/' . $document->id . '/versions', [
            'file' => UploadedFile::fake()->create('expense-guidelines-v2.pdf', 350, 'application/pdf'),
            'change_notes' => 'Updated reimbursement cap section.',
        ], [
            'Accept' => 'application/json',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('version.version_number', 2)
            ->assertJsonPath('document.latest_version.version_number', 2)
            ->assertJsonPath('document.versions.0.version_number', 2)
            ->assertJsonPath('document.versions.1.version_number', 1);

        $document->refresh();

        $this->assertSame('expense-guidelines-v2.pdf', $document->file_name);

        $this->assertDatabaseHas('document_versions', [
            'document_id' => $document->id,
            'version_number' => 2,
            'file_name' => 'expense-guidelines-v2.pdf',
            'change_notes' => 'Updated reimbursement cap section.',
            'uploaded_by' => $manager->id,
        ]);

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'user_id' => $manager->id,
            'action' => 'version_uploaded',
        ]);
    }

    public function test_manager_cannot_upload_new_document_version_for_document_owned_by_another_manager(): void
    {
        Storage::fake('local');

        $ownerManager = $this->createUser('manager', $this->departmentA->id);
        $otherManager = $this->createUser('manager', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Owner Specific Document',
            'uploaded_by' => $ownerManager->id,
            'department_id' => $this->departmentA->id,
        ]);

        Sanctum::actingAs($otherManager);

        $response = $this->post('/api/v1/documents/' . $document->id . '/versions', [
            'file' => UploadedFile::fake()->create('owner-specific-v2.pdf', 150, 'application/pdf'),
            'change_notes' => 'Attempted unauthorized update',
        ], [
            'Accept' => 'application/json',
        ]);

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');

        $this->assertDatabaseCount('document_versions', 1);
    }

    public function test_user_can_download_specific_document_version(): void
    {
        Storage::fake('local');

        $employee = $this->createUser('employee', $this->departmentA->id);
        $manager = $this->createUser('manager', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Travel Policy',
            'uploaded_by' => $manager->id,
            'access_level' => 'public',
            'file_name' => 'travel-policy-v1.pdf',
            'file_path' => 'documents/travel-policy-v1.pdf',
            'download_count' => 0,
        ]);

        $versionTwo = $document->versions()->create([
            'version_number' => 2,
            'file_name' => 'travel-policy-v2.pdf',
            'file_path' => 'documents/travel-policy-v2.pdf',
            'file_type' => 'pdf',
            'file_size' => 2048,
            'change_notes' => 'Added travel class policy.',
            'uploaded_by' => $manager->id,
        ]);

        $document->forceFill([
            'file_name' => $versionTwo->file_name,
            'file_path' => $versionTwo->file_path,
            'file_type' => $versionTwo->file_type,
            'file_size' => $versionTwo->file_size,
        ])->save();

        $versionOne = $document->versions()->where('version_number', 1)->firstOrFail();

        Storage::disk('local')->put($versionOne->file_path, 'version-1-content');
        Storage::disk('local')->put($versionTwo->file_path, 'version-2-content');

        Sanctum::actingAs($employee);

        $response = $this->get('/api/v1/documents/' . $document->id . '/versions/' . $versionOne->id . '/download');

        $response->assertOk();

        $contentDisposition = (string) $response->headers->get('content-disposition');

        $this->assertStringContainsString('attachment;', $contentDisposition);
        $this->assertStringContainsString($versionOne->file_name, $contentDisposition);

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'download_count' => 1,
        ]);
    }

    public function test_user_can_preview_specific_document_version_inline(): void
    {
        Storage::fake('local');

        $employee = $this->createUser('employee', $this->departmentA->id);
        $manager = $this->createUser('manager', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Benefits Guide',
            'uploaded_by' => $manager->id,
            'access_level' => 'public',
            'file_name' => 'benefits-guide-v1.pdf',
            'file_path' => 'documents/benefits-guide-v1.pdf',
            'file_type' => 'pdf',
        ]);

        $versionTwo = $document->versions()->create([
            'version_number' => 2,
            'file_name' => 'benefits-guide-v2.pdf',
            'file_path' => 'documents/benefits-guide-v2.pdf',
            'file_type' => 'pdf',
            'file_size' => 3072,
            'change_notes' => 'Expanded benefits section.',
            'uploaded_by' => $manager->id,
        ]);

        $document->forceFill([
            'file_name' => $versionTwo->file_name,
            'file_path' => $versionTwo->file_path,
            'file_type' => $versionTwo->file_type,
            'file_size' => $versionTwo->file_size,
        ])->save();

        $versionOne = $document->versions()->where('version_number', 1)->firstOrFail();

        Storage::disk('local')->put($versionOne->file_path, 'version-1-preview-content');
        Storage::disk('local')->put($versionTwo->file_path, 'version-2-preview-content');

        Sanctum::actingAs($employee);

        $response = $this->get('/api/v1/documents/' . $document->id . '/versions/' . $versionOne->id . '/preview');

        $response->assertOk();

        $contentDisposition = (string) $response->headers->get('content-disposition');
        $contentType = (string) $response->headers->get('content-type');

        $this->assertStringContainsString('inline;', $contentDisposition);
        $this->assertStringContainsString($versionOne->file_name, $contentDisposition);
        $this->assertStringContainsString('application/pdf', $contentType);
    }

    public function test_manager_can_delete_non_latest_document_version(): void
    {
        Storage::fake('local');

        $manager = $this->createUser('manager', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Leave Policy',
            'uploaded_by' => $manager->id,
            'department_id' => $this->departmentA->id,
            'file_name' => 'leave-policy-v1.pdf',
            'file_path' => 'documents/leave-policy-v1.pdf',
            'file_type' => 'pdf',
        ]);

        $versionTwo = $document->versions()->create([
            'version_number' => 2,
            'file_name' => 'leave-policy-v2.pdf',
            'file_path' => 'documents/leave-policy-v2.pdf',
            'file_type' => 'pdf',
            'file_size' => 4096,
            'change_notes' => 'Revised leave eligibility.',
            'uploaded_by' => $manager->id,
        ]);

        $document->forceFill([
            'file_name' => $versionTwo->file_name,
            'file_path' => $versionTwo->file_path,
            'file_type' => $versionTwo->file_type,
            'file_size' => $versionTwo->file_size,
        ])->save();

        $versionOne = $document->versions()->where('version_number', 1)->firstOrFail();

        Storage::disk('local')->put($versionOne->file_path, 'version-1-content');
        Storage::disk('local')->put($versionTwo->file_path, 'version-2-content');

        Sanctum::actingAs($manager);

        $response = $this->deleteJson('/api/v1/documents/' . $document->id . '/versions/' . $versionOne->id);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Document version deleted successfully.')
            ->assertJsonPath('document.latest_version.version_number', 2)
            ->assertJsonCount(1, 'document.versions');

        $this->assertDatabaseMissing('document_versions', [
            'id' => $versionOne->id,
        ]);

        $this->assertTrue(Storage::disk('local')->exists($versionTwo->file_path));
        $this->assertFalse(Storage::disk('local')->exists($versionOne->file_path));

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'user_id' => $manager->id,
            'action' => 'version_deleted',
        ]);
    }

    public function test_manager_cannot_delete_latest_document_version(): void
    {
        Storage::fake('local');

        $manager = $this->createUser('manager', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Code of Conduct',
            'uploaded_by' => $manager->id,
            'file_name' => 'code-of-conduct-v1.pdf',
            'file_path' => 'documents/code-of-conduct-v1.pdf',
            'file_type' => 'pdf',
        ]);

        Storage::disk('local')->put($document->file_path, 'code-of-conduct-v1-content');

        Sanctum::actingAs($manager);

        $latestVersion = $document->latestVersion;

        $response = $this->deleteJson('/api/v1/documents/' . $document->id . '/versions/' . $latestVersion->id);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Latest version cannot be deleted. Upload a newer version first.');

        $this->assertDatabaseHas('document_versions', [
            'id' => $latestVersion->id,
        ]);

        $this->assertTrue(Storage::disk('local')->exists($document->file_path));
    }

    public function test_manager_cannot_delete_version_of_document_owned_by_another_manager(): void
    {
        Storage::fake('local');

        $ownerManager = $this->createUser('manager', $this->departmentA->id);
        $otherManager = $this->createUser('manager', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Owner Versioned Doc',
            'uploaded_by' => $ownerManager->id,
            'department_id' => $this->departmentA->id,
            'file_name' => 'owner-doc-v1.pdf',
            'file_path' => 'documents/owner-doc-v1.pdf',
        ]);

        $versionTwo = $document->versions()->create([
            'version_number' => 2,
            'file_name' => 'owner-doc-v2.pdf',
            'file_path' => 'documents/owner-doc-v2.pdf',
            'file_type' => 'pdf',
            'file_size' => 2048,
            'uploaded_by' => $ownerManager->id,
        ]);

        $document->forceFill([
            'file_name' => $versionTwo->file_name,
            'file_path' => $versionTwo->file_path,
            'file_type' => $versionTwo->file_type,
            'file_size' => $versionTwo->file_size,
        ])->save();

        $versionOne = $document->versions()->where('version_number', 1)->firstOrFail();

        Storage::disk('local')->put($versionOne->file_path, 'owner-v1');
        Storage::disk('local')->put($versionTwo->file_path, 'owner-v2');

        Sanctum::actingAs($otherManager);

        $response = $this->deleteJson('/api/v1/documents/' . $document->id . '/versions/' . $versionOne->id);

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');

        $this->assertDatabaseHas('document_versions', [
            'id' => $versionOne->id,
        ]);
    }

    public function test_document_search_matches_text_from_previous_versions(): void
    {
        $admin = $this->createUser('admin');
        $manager = $this->createUser('manager', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Compensation Handbook',
            'uploaded_by' => $manager->id,
            'file_type' => 'pdf',
            'pdf_text_content' => 'legacy-clause retirement benefits matrix',
            'pdf_text_extracted_at' => now(),
        ]);

        $document->versions()->create([
            'version_number' => 2,
            'file_name' => 'compensation-handbook-v2.pdf',
            'file_path' => 'documents/compensation-handbook-v2.pdf',
            'file_type' => 'pdf',
            'file_size' => 3072,
            'pdf_text_content' => 'new compensation band and travel allowance updates',
            'pdf_text_extracted_at' => now(),
            'change_notes' => 'Updated compensation section.',
            'uploaded_by' => $manager->id,
        ]);

        $document->forceFill([
            'file_name' => 'compensation-handbook-v2.pdf',
            'file_path' => 'documents/compensation-handbook-v2.pdf',
            'file_type' => 'pdf',
            'file_size' => 3072,
            'pdf_text_content' => 'new compensation band and travel allowance updates',
            'pdf_text_extracted_at' => now(),
        ])->save();

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/documents?search=legacy-clause&per_page=all');

        $response->assertOk()->assertJsonCount(1);

        $this->assertSame([$document->id], collect($response->json())->pluck('id')->all());
    }

    public function test_user_can_search_documents(): void
    {
        $admin = $this->createUser('admin');

        $matchingDocument = $this->createDocument([
            'title' => 'Security Guidelines 2026',
            'description' => 'Mandatory security controls',
        ]);

        $this->createDocument([
            'title' => 'Holiday Calendar 2026',
            'description' => 'Company holidays',
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/documents?search=security&per_page=all');

        $response->assertOk()->assertJsonCount(1);

        $this->assertSame([$matchingDocument->id], collect($response->json())->pluck('id')->all());
    }

    public function test_user_can_search_documents_by_pdf_text_content(): void
    {
        $admin = $this->createUser('admin');

        $matchingDocument = $this->createDocument([
            'title' => 'Travel Claim Form',
            'description' => 'Travel reimbursement procedures',
            'file_type' => 'pdf',
            'pdf_text_content' => 'Annual bonus policy and payroll adjustment details for 2026',
            'pdf_text_extracted_at' => now(),
        ]);

        $this->createDocument([
            'title' => 'Recruitment Plan',
            'description' => 'Hiring roadmap for Q3',
            'file_type' => 'pdf',
            'pdf_text_content' => 'Talent pipeline and interview steps',
            'pdf_text_extracted_at' => now(),
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/documents?search=payroll%20adjustment&per_page=all');

        $response->assertOk()->assertJsonCount(1);

        $this->assertSame([$matchingDocument->id], collect($response->json())->pluck('id')->all());
    }

    public function test_user_can_filter_documents_by_category(): void
    {
        $admin = $this->createUser('admin');

        $matchingDocument = $this->createDocument([
            'title' => 'Finance Policy',
            'category_id' => $this->categoryA->id,
        ]);

        $this->createDocument([
            'title' => 'Employee Guide',
            'category_id' => $this->categoryB->id,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/documents?category_id=' . $this->categoryA->id . '&per_page=all');

        $response->assertOk()->assertJsonCount(1);

        $this->assertSame([$matchingDocument->id], collect($response->json())->pluck('id')->all());
    }

    public function test_user_can_filter_documents_by_upload_date_range(): void
    {
        $admin = $this->createUser('admin');

        Carbon::setTestNow('2026-02-10 09:00:00');
        $outsideStartRange = $this->createDocument(['title' => 'Outside Start Range']);

        Carbon::setTestNow('2026-02-15 09:00:00');
        $insideRangeA = $this->createDocument(['title' => 'Inside Range A']);

        Carbon::setTestNow('2026-02-20 09:00:00');
        $insideRangeB = $this->createDocument(['title' => 'Inside Range B']);

        Carbon::setTestNow('2026-02-25 09:00:00');
        $outsideEndRange = $this->createDocument(['title' => 'Outside End Range']);

        Carbon::setTestNow();

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/documents?uploaded_from=2026-02-15&uploaded_to=2026-02-20&per_page=all');

        $response->assertOk()->assertJsonCount(2);

        $resultIds = collect($response->json())->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$insideRangeA->id, $insideRangeB->id], $resultIds);
        $this->assertNotContains($outsideStartRange->id, $resultIds);
        $this->assertNotContains($outsideEndRange->id, $resultIds);
    }

    public function test_document_index_rejects_invalid_uploaded_date_range(): void
    {
        $admin = $this->createUser('admin');

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/documents?uploaded_from=2026-02-20&uploaded_to=2026-02-10');

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['uploaded_to']);
    }

    public function test_admin_can_delete_any_document(): void
    {
        Storage::fake('local');

        $manager = $this->createUser('manager', $this->departmentB->id);
        $admin = $this->createUser('admin');

        $document = $this->createDocument([
            'title' => 'Admin Deletion Target',
            'department_id' => $this->departmentB->id,
            'uploaded_by' => $manager->id,
            'file_path' => 'documents/admin-delete-target.pdf',
        ]);

        Storage::disk('local')->put($document->file_path, 'dummy-file-content');
        Sanctum::actingAs($admin);

        $response = $this->deleteJson('/api/v1/documents/' . $document->id);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Document deleted successfully');

        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
        $this->assertFalse(Storage::disk('local')->exists($document->file_path));
    }

    public function test_manager_cannot_delete_another_managers_document(): void
    {
        Storage::fake('local');

        $ownerManager = $this->createUser('manager', $this->departmentA->id);
        $otherManager = $this->createUser('manager', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Manager A Private Upload',
            'uploaded_by' => $ownerManager->id,
            'department_id' => $this->departmentA->id,
            'file_path' => 'documents/manager-a-upload.pdf',
        ]);

        Storage::disk('local')->put($document->file_path, 'dummy-file-content');
        Sanctum::actingAs($otherManager);

        $response = $this->deleteJson('/api/v1/documents/' . $document->id);

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');

        $this->assertDatabaseHas('documents', ['id' => $document->id]);
        $this->assertTrue(Storage::disk('local')->exists($document->file_path));
    }

    public function test_manager_can_delete_own_document(): void
    {
        Storage::fake('local');

        $manager = $this->createUser('manager', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Manager Own Upload',
            'uploaded_by' => $manager->id,
            'department_id' => $this->departmentA->id,
            'file_path' => 'documents/manager-own-upload.pdf',
        ]);

        Storage::disk('local')->put($document->file_path, 'dummy-file-content');
        Sanctum::actingAs($manager);

        $response = $this->deleteJson('/api/v1/documents/' . $document->id);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Document deleted successfully');

        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
        $this->assertFalse(Storage::disk('local')->exists($document->file_path));
    }

    public function test_employee_can_only_see_public_documents_in_document_index(): void
    {
        $employee = $this->createUser('employee', $this->departmentA->id);

        $publicDocument = $this->createDocument([
            'title' => 'Public Document',
            'access_level' => 'public',
            'department_id' => $this->departmentA->id,
        ]);

        $this->createDocument([
            'title' => 'Department Document',
            'access_level' => 'department',
            'department_id' => $this->departmentA->id,
        ]);

        $this->createDocument([
            'title' => 'Private Document',
            'access_level' => 'private',
            'department_id' => $this->departmentA->id,
        ]);

        Sanctum::actingAs($employee);

        $response = $this->getJson('/api/v1/documents?per_page=all');

        $response->assertOk()->assertJsonCount(1);

        $this->assertSame([$publicDocument->id], collect($response->json())->pluck('id')->all());
    }

    public function test_pdf_text_search_still_respects_visibility_rules(): void
    {
        $employee = $this->createUser('employee', $this->departmentA->id);

        $publicDocument = $this->createDocument([
            'title' => 'Public Benefits Guide',
            'access_level' => 'public',
            'pdf_text_content' => 'confidential-token visible public snippet',
            'pdf_text_extracted_at' => now(),
        ]);

        $this->createDocument([
            'title' => 'Private Payroll Notes',
            'access_level' => 'private',
            'department_id' => $this->departmentA->id,
            'pdf_text_content' => 'confidential-token hidden private snippet',
            'pdf_text_extracted_at' => now(),
        ]);

        Sanctum::actingAs($employee);

        $response = $this->getJson('/api/v1/documents?search=confidential-token&per_page=all');

        $response->assertOk()->assertJsonCount(1);

        $this->assertSame([$publicDocument->id], collect($response->json())->pluck('id')->all());
    }

    public function test_user_can_sort_documents_by_name_ascending(): void
    {
        $admin = $this->createUser('admin');

        $docA = $this->createDocument(['title' => 'Alpha Document']);
        $docB = $this->createDocument(['title' => 'Beta Document']);
        $docC = $this->createDocument(['title' => 'Gamma Document']);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/documents?per_page=all&sort_by=name&sort_dir=asc');

        $response->assertOk()->assertJsonCount(3);

        $sortedIds = collect($response->json())->pluck('id')->all();

        $this->assertSame([$docA->id, $docB->id, $docC->id], $sortedIds);
    }

    public function test_document_index_defaults_to_20_items_per_page(): void
    {
        $admin = $this->createUser('admin');

        foreach (range(1, 25) as $number) {
            $this->createDocument(['title' => 'Document #' . $number]);
        }

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/documents');

        $response
            ->assertOk()
            ->assertJsonPath('per_page', 20)
            ->assertJsonPath('total', 25)
            ->assertJsonCount(20, 'data');
    }

    public function test_user_can_download_accessible_document_and_download_count_is_incremented(): void
    {
        Storage::fake('local');

        $employee = $this->createUser('employee', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Downloadable Policy',
            'access_level' => 'public',
            'file_name' => 'downloadable-policy.pdf',
            'file_path' => 'documents/downloadable-policy.pdf',
            'download_count' => 0,
        ]);

        Storage::disk('local')->put($document->file_path, 'download file content');
        Sanctum::actingAs($employee);

        $response = $this->get('/api/v1/documents/' . $document->id . '/download');

        $response->assertOk();

        $contentDisposition = (string) $response->headers->get('content-disposition');

        $this->assertStringContainsString('attachment;', $contentDisposition);
        $this->assertStringContainsString($document->file_name, $contentDisposition);

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'download_count' => 1,
        ]);

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'user_id' => $employee->id,
            'action' => 'downloaded',
        ]);
    }

    public function test_user_can_view_accessible_document_and_view_activity_is_logged(): void
    {
        $employee = $this->createUser('employee', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Visible Policy',
            'access_level' => 'public',
            'file_name' => 'visible-policy.pdf',
        ]);

        Sanctum::actingAs($employee);

        $response = $this->getJson('/api/v1/documents/' . $document->id);

        $response
            ->assertOk()
            ->assertJsonPath('id', $document->id)
            ->assertJsonPath('title', 'Visible Policy');

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'user_id' => $employee->id,
            'action' => 'viewed',
        ]);
    }

    public function test_rapid_duplicate_view_requests_only_log_single_view_activity(): void
    {
        Carbon::setTestNow('2026-02-15 09:00:00');

        $employee = $this->createUser('employee', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Single View Event Policy',
            'access_level' => 'public',
            'file_name' => 'single-view-policy.pdf',
        ]);

        Sanctum::actingAs($employee);

        $this->getJson('/api/v1/documents/' . $document->id)->assertOk();
        $this->getJson('/api/v1/documents/' . $document->id)->assertOk();

        $this->assertSame(
            1,
            \App\Models\DocumentActivity::query()
                ->where('user_id', $employee->id)
                ->where('document_id', $document->id)
                ->where('action', 'viewed')
                ->count()
        );

        Carbon::setTestNow();
    }

    public function test_employee_cannot_download_private_document(): void
    {
        Storage::fake('local');

        $employee = $this->createUser('employee', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Private Strategy Plan',
            'access_level' => 'private',
            'download_count' => 0,
            'file_path' => 'documents/private-strategy-plan.pdf',
        ]);

        Storage::disk('local')->put($document->file_path, 'private-file-content');
        Sanctum::actingAs($employee);

        $response = $this->getJson('/api/v1/documents/' . $document->id . '/download');

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'download_count' => 0,
        ]);
    }

    public function test_user_can_preview_accessible_document_inline(): void
    {
        Storage::fake('local');

        $employee = $this->createUser('employee', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Previewable Policy',
            'access_level' => 'public',
            'file_name' => 'previewable-policy.pdf',
            'file_path' => 'documents/previewable-policy.pdf',
            'file_type' => 'pdf',
            'download_count' => 0,
        ]);

        Storage::disk('local')->put($document->file_path, 'preview-content');
        Sanctum::actingAs($employee);

        $response = $this->get('/api/v1/documents/' . $document->id . '/preview');

        $response->assertOk();

        $contentDisposition = (string) $response->headers->get('content-disposition');
        $contentType = (string) $response->headers->get('content-type');

        $this->assertStringContainsString('inline;', $contentDisposition);
        $this->assertStringContainsString($document->file_name, $contentDisposition);
        $this->assertStringContainsString('application/pdf', $contentType);

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'download_count' => 0,
        ]);

        $this->assertDatabaseMissing('document_activities', [
            'document_id' => $document->id,
            'action' => 'previewed',
        ]);
    }

    public function test_employee_cannot_preview_private_document(): void
    {
        Storage::fake('local');

        $employee = $this->createUser('employee', $this->departmentA->id);

        $document = $this->createDocument([
            'title' => 'Private Preview',
            'access_level' => 'private',
            'file_name' => 'private-preview.pdf',
            'file_path' => 'documents/private-preview.pdf',
            'file_type' => 'pdf',
        ]);

        Storage::disk('local')->put($document->file_path, 'private-preview-content');
        Sanctum::actingAs($employee);

        $response = $this->getJson('/api/v1/documents/' . $document->id . '/preview');

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
    }

    private function createUser(string $role, ?int $departmentId = null): User
    {
        return User::factory()->create([
            'role' => $role,
            'department_id' => $departmentId,
        ]);
    }

    private function createDocument(array $attributes = []): Document
    {
        $departmentId = $attributes['department_id'] ?? $this->departmentA->id;

        $defaultAttributes = [
            'title' => 'Document ' . Str::uuid(),
            'description' => 'Test document description',
            'pdf_text_content' => null,
            'pdf_text_extracted_at' => null,
            'file_name' => 'document.pdf',
            'file_path' => 'documents/' . Str::uuid() . '.pdf',
            'file_type' => 'pdf',
            'file_size' => 1024,
            'category_id' => $this->categoryA->id,
            'department_id' => $departmentId,
            'uploaded_by' => $this->createUser('manager', $departmentId)->id,
            'access_level' => 'public',
            'download_count' => 0,
        ];

        return Document::create(array_merge($defaultAttributes, $attributes));
    }
}
