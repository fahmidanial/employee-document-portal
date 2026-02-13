<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\DocumentCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Tests\TestCase;

class ApiStatusAndValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_validation_returns_422_with_clear_messages(): void
    {
        $response = $this->postJson('/api/v1/register', []);

        $response
            ->assertStatus(422)
            ->assertJsonPath('message', 'Validation failed. Please review the input fields and try again.')
            ->assertJsonPath('errors.name.0', 'Name is required. Please provide the full name.')
            ->assertJsonPath('errors.email.0', 'Email is required. Please provide an email address.')
            ->assertJsonPath('errors.password.0', 'Password is required.');
    }

    public function test_login_with_invalid_credentials_returns_401(): void
    {
        User::factory()->create([
            'email' => 'manager@example.com',
            'password' => Hash::make('password123'),
            'role' => 'manager',
        ]);

        $response = $this->postJson('/api/v1/login', [
            'email' => 'manager@example.com',
            'password' => 'invalid-password',
        ]);

        $response
            ->assertStatus(401)
            ->assertJsonPath('message', 'Invalid email or password. Please verify your credentials and try again.');
    }

    public function test_bad_request_returns_400(): void
    {
        Route::get('/api/v1/testing/bad-request', function () {
            throw new BadRequestHttpException('Invalid payload format');
        });

        $response = $this->getJson('/api/v1/testing/bad-request');

        $response
            ->assertStatus(400)
            ->assertJsonPath('message', 'Bad request. Please verify your request format and parameters.');
    }

    public function test_unauthenticated_request_returns_401(): void
    {
        $response = $this->getJson('/api/v1/user');

        $response
            ->assertStatus(401)
            ->assertJsonPath('message', 'Authentication required. Please log in and try again.');
    }

    public function test_forbidden_action_returns_403(): void
    {
        $department = Department::create(['name' => 'IT']);
        $category = DocumentCategory::create([
            'title' => 'Policy',
            'description' => 'Policy documents',
        ]);

        $employee = User::factory()->create([
            'role' => 'employee',
            'department_id' => $department->id,
        ]);

        Sanctum::actingAs($employee);
        Storage::fake('local');

        $response = $this->post('/api/v1/documents', [
            'title' => 'Employee Document',
            'description' => 'Should not be allowed',
            'category_id' => $category->id,
            'department_id' => $department->id,
            'access_level' => 'public',
            'file' => UploadedFile::fake()->create('sample.pdf', 100, 'application/pdf'),
        ], [
            'Accept' => 'application/json',
        ]);

        $response
            ->assertStatus(403)
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
    }

    public function test_document_index_validation_returns_422(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'department_id' => null,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/documents?per_page=zero');

        $response
            ->assertStatus(422)
            ->assertJsonPath('message', 'Validation failed. Please review the input fields and try again.')
            ->assertJsonPath('errors.per_page.0', 'per_page must be a positive number (for example: 10) or the word "all".');
    }

    public function test_document_store_validation_returns_422_with_clear_messages(): void
    {
        $department = Department::create(['name' => 'Finance']);

        $manager = User::factory()->create([
            'role' => 'manager',
            'department_id' => $department->id,
        ]);

        Sanctum::actingAs($manager);

        $response = $this->post('/api/v1/documents', [], [
            'Accept' => 'application/json',
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonPath('errors.title.0', 'Document title is required.')
            ->assertJsonPath('errors.category_id.0', 'Category is required. Please select a category.')
            ->assertJsonPath('errors.access_level.0', 'Access level is required. Please choose one.')
            ->assertJsonPath('errors.file.0', 'A file is required. Please select a document file to upload.');
    }

    public function test_document_not_found_returns_404(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'department_id' => null,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/documents/999999');

        $response
            ->assertStatus(404)
            ->assertJsonPath('message', 'The requested resource was not found.');
    }

    public function test_unknown_endpoint_returns_404(): void
    {
        $response = $this->getJson('/api/v1/does-not-exist');

        $response
            ->assertStatus(404)
            ->assertJsonPath('message', 'The requested endpoint was not found.');
    }

    public function test_unhandled_server_error_returns_500(): void
    {
        Route::get('/api/v1/testing/server-error', function () {
            throw new \RuntimeException('Boom');
        });

        $response = $this->getJson('/api/v1/testing/server-error');

        $response
            ->assertStatus(500)
            ->assertJsonPath('message', 'An unexpected server error occurred. Please try again later.');
    }
}
