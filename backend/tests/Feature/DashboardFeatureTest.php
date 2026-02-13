<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentActivity;
use App\Models\DocumentCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_stats_are_scoped_to_visible_documents(): void
    {
        $department = Department::create(['name' => 'Finance']);
        $category = DocumentCategory::create([
            'title' => 'Policy',
            'description' => 'Policy docs',
        ]);

        $manager = User::factory()->create([
            'role' => 'manager',
            'department_id' => $department->id,
        ]);

        $employee = User::factory()->create([
            'role' => 'employee',
            'department_id' => $department->id,
        ]);

        Document::create([
            'title' => 'Public Policy',
            'description' => 'Visible to employee',
            'file_name' => 'public-policy.pdf',
            'file_path' => 'documents/public-policy.pdf',
            'file_type' => 'pdf',
            'file_size' => 1024,
            'category_id' => $category->id,
            'department_id' => $department->id,
            'uploaded_by' => $manager->id,
            'access_level' => 'public',
            'download_count' => 3,
        ]);

        Document::create([
            'title' => 'Private Policy',
            'description' => 'Not visible to employee',
            'file_name' => 'private-policy.pdf',
            'file_path' => 'documents/private-policy.pdf',
            'file_type' => 'pdf',
            'file_size' => 1024,
            'category_id' => $category->id,
            'department_id' => $department->id,
            'uploaded_by' => $manager->id,
            'access_level' => 'private',
            'download_count' => 7,
        ]);

        Sanctum::actingAs($employee);

        $response = $this->getJson('/api/v1/dashboard/stats');

        $response
            ->assertOk()
            ->assertJsonPath('total_documents', 1)
            ->assertJsonPath('total_downloads', 3)
            ->assertJsonStructure([
                'downloads_by_category',
                'downloads_by_department',
                'top_documents',
            ]);
    }

    public function test_dashboard_activities_are_scoped_and_limited(): void
    {
        $department = Department::create(['name' => 'IT']);
        $category = DocumentCategory::create([
            'title' => 'Guide',
            'description' => 'Guide docs',
        ]);

        $manager = User::factory()->create([
            'role' => 'manager',
            'department_id' => $department->id,
        ]);

        $employee = User::factory()->create([
            'role' => 'employee',
            'department_id' => $department->id,
        ]);

        $publicDocument = Document::create([
            'title' => 'Public Guide',
            'description' => 'Visible',
            'file_name' => 'public-guide.pdf',
            'file_path' => 'documents/public-guide.pdf',
            'file_type' => 'pdf',
            'file_size' => 2048,
            'category_id' => $category->id,
            'department_id' => $department->id,
            'uploaded_by' => $manager->id,
            'access_level' => 'public',
            'download_count' => 1,
        ]);

        $privateDocument = Document::create([
            'title' => 'Private Guide',
            'description' => 'Not visible',
            'file_name' => 'private-guide.pdf',
            'file_path' => 'documents/private-guide.pdf',
            'file_type' => 'pdf',
            'file_size' => 2048,
            'category_id' => $category->id,
            'department_id' => $department->id,
            'uploaded_by' => $manager->id,
            'access_level' => 'private',
            'download_count' => 1,
        ]);

        DocumentActivity::create([
            'user_id' => $manager->id,
            'document_id' => $publicDocument->id,
            'action' => 'uploaded',
            'metadata' => ['title' => $publicDocument->title],
            'created_at' => now()->subMinutes(2),
            'updated_at' => now()->subMinutes(2),
        ]);

        DocumentActivity::create([
            'user_id' => $manager->id,
            'document_id' => $publicDocument->id,
            'action' => 'downloaded',
            'metadata' => ['title' => $publicDocument->title],
            'created_at' => now()->subMinute(),
            'updated_at' => now()->subMinute(),
        ]);

        DocumentActivity::create([
            'user_id' => $manager->id,
            'document_id' => $privateDocument->id,
            'action' => 'downloaded',
            'metadata' => ['title' => $privateDocument->title],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($employee);

        $response = $this->getJson('/api/v1/dashboard/activities?limit=1');

        $response
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.document_id', $publicDocument->id)
            ->assertJsonPath('0.action', 'downloaded');
    }
}
