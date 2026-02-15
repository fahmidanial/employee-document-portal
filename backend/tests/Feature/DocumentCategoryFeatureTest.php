<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DocumentCategoryFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        $this->department = Department::create([
            'name' => 'Finance',
        ]);
    }

    public function test_authenticated_user_can_list_categories(): void
    {
        DocumentCategory::create([
            'title' => 'Guide',
            'description' => 'Guide documents',
        ]);

        DocumentCategory::create([
            'title' => 'Policy',
            'description' => 'Policy documents',
        ]);

        $employee = $this->createUser('employee');
        Sanctum::actingAs($employee);

        $response = $this->getJson('/api/v1/categories');

        $response
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.title', 'Guide')
            ->assertJsonPath('1.title', 'Policy');
    }

    public function test_admin_can_create_category(): void
    {
        $admin = $this->createUser('admin');
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/v1/categories', [
            'title' => 'Procedure',
            'description' => 'Procedure documents',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('title', 'Procedure')
            ->assertJsonPath('description', 'Procedure documents');

        $this->assertDatabaseHas('document_categories', [
            'title' => 'Procedure',
            'description' => 'Procedure documents',
        ]);
    }

    public function test_non_admin_cannot_create_category(): void
    {
        $manager = $this->createUser('manager');
        Sanctum::actingAs($manager);

        $response = $this->postJson('/api/v1/categories', [
            'title' => 'Procedure',
            'description' => 'Procedure documents',
        ]);

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
    }

    public function test_create_category_validates_required_fields_and_unique_title(): void
    {
        $admin = $this->createUser('admin');
        Sanctum::actingAs($admin);

        DocumentCategory::create([
            'title' => 'Policy',
            'description' => 'Policy documents',
        ]);

        $missingFieldsResponse = $this->postJson('/api/v1/categories', []);

        $missingFieldsResponse
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'description']);

        $duplicateTitleResponse = $this->postJson('/api/v1/categories', [
            'title' => 'Policy',
            'description' => 'Duplicate title',
        ]);

        $duplicateTitleResponse
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title']);
    }

    public function test_admin_can_update_category(): void
    {
        $admin = $this->createUser('admin');
        Sanctum::actingAs($admin);

        $category = DocumentCategory::create([
            'title' => 'Form',
            'description' => 'Form documents',
        ]);

        $response = $this->patchJson('/api/v1/categories/' . $category->id, [
            'title' => 'Template',
            'description' => 'Template documents',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('title', 'Template')
            ->assertJsonPath('description', 'Template documents');

        $this->assertDatabaseHas('document_categories', [
            'id' => $category->id,
            'title' => 'Template',
            'description' => 'Template documents',
        ]);
    }

    public function test_non_admin_cannot_update_category(): void
    {
        $manager = $this->createUser('manager');
        Sanctum::actingAs($manager);

        $category = DocumentCategory::create([
            'title' => 'Form',
            'description' => 'Form documents',
        ]);

        $response = $this->patchJson('/api/v1/categories/' . $category->id, [
            'title' => 'Updated',
        ]);

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
    }

    public function test_update_category_validates_unique_title_and_requires_updatable_fields(): void
    {
        $admin = $this->createUser('admin');
        Sanctum::actingAs($admin);

        $categoryA = DocumentCategory::create([
            'title' => 'Form',
            'description' => 'Form documents',
        ]);

        $categoryB = DocumentCategory::create([
            'title' => 'Guide',
            'description' => 'Guide documents',
        ]);

        $duplicateTitleResponse = $this->patchJson('/api/v1/categories/' . $categoryA->id, [
            'title' => $categoryB->title,
        ]);

        $duplicateTitleResponse
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title']);

        $emptyPayloadResponse = $this->patchJson('/api/v1/categories/' . $categoryA->id, []);

        $emptyPayloadResponse
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request']);
    }

    public function test_admin_can_delete_unused_category(): void
    {
        $admin = $this->createUser('admin');
        Sanctum::actingAs($admin);

        $category = DocumentCategory::create([
            'title' => 'Unused',
            'description' => 'Unused category',
        ]);

        $response = $this->deleteJson('/api/v1/categories/' . $category->id);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Category deleted successfully.');

        $this->assertDatabaseMissing('document_categories', [
            'id' => $category->id,
        ]);
    }

    public function test_non_admin_cannot_delete_category(): void
    {
        $manager = $this->createUser('manager');
        Sanctum::actingAs($manager);

        $category = DocumentCategory::create([
            'title' => 'General',
            'description' => 'General category',
        ]);

        $response = $this->deleteJson('/api/v1/categories/' . $category->id);

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
    }

    public function test_admin_cannot_delete_category_that_is_used_by_documents(): void
    {
        $admin = $this->createUser('admin');
        Sanctum::actingAs($admin);

        $category = DocumentCategory::create([
            'title' => 'Policy',
            'description' => 'Policy category',
        ]);

        $this->createDocumentForCategory($category);

        $response = $this->deleteJson('/api/v1/categories/' . $category->id);

        $response
            ->assertStatus(409)
            ->assertJsonPath('message', 'Category cannot be deleted because it is assigned to existing documents.');

        $this->assertDatabaseHas('document_categories', [
            'id' => $category->id,
        ]);
    }

    private function createUser(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'department_id' => $role === 'admin' ? null : $this->department->id,
        ]);
    }

    private function createDocumentForCategory(DocumentCategory $category): Document
    {
        $uploader = $this->createUser('manager');

        return Document::create([
            'title' => 'Document ' . Str::uuid(),
            'description' => 'Test document',
            'file_name' => 'test-document.pdf',
            'file_path' => 'documents/' . Str::uuid() . '.pdf',
            'file_type' => 'pdf',
            'file_size' => 1024,
            'category_id' => $category->id,
            'department_id' => $this->department->id,
            'uploaded_by' => $uploader->id,
            'access_level' => 'public',
            'download_count' => 0,
        ]);
    }
}
