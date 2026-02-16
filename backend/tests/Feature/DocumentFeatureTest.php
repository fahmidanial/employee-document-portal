<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
            ->assertJsonPath('department_id', $this->departmentA->id);

        $document = Document::where('title', 'Team Policy')->firstOrFail();

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'uploaded_by' => $manager->id,
            'department_id' => $this->departmentA->id,
            'access_level' => 'public',
        ]);

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'user_id' => $manager->id,
            'action' => 'uploaded',
        ]);

        $this->assertTrue(Storage::disk('local')->exists($document->file_path));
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

            $this->assertDatabaseHas('document_activities', [
                'document_id' => $document->id,
                'user_id' => $manager->id,
                'action' => 'uploaded',
            ]);
        }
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
