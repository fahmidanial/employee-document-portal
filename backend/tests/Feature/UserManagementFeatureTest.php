<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserManagementFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Department $departmentA;
    private Department $departmentB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->departmentA = Department::create(['name' => 'Finance']);
        $this->departmentB = Department::create(['name' => 'Human Resources']);
    }

    public function test_admin_can_list_users(): void
    {
        $admin = $this->createUser('admin', null, 'Admin User', 'admin.user@example.com');
        $manager = $this->createUser('manager', $this->departmentA->id, 'Manager User', 'manager.user@example.com');

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/users');

        $response
            ->assertOk()
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 1)
            ->assertJsonPath('total', 2)
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment([
                'id' => $manager->id,
                'email' => 'manager.user@example.com',
                'role' => 'manager',
            ]);
    }

    public function test_admin_can_list_users_with_custom_per_page(): void
    {
        $admin = $this->createUser('admin', null);
        User::factory()->count(25)->create([
            'role' => 'employee',
            'department_id' => $this->departmentA->id,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/users?per_page=10');

        $response
            ->assertOk()
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 3)
            ->assertJsonPath('per_page', 10)
            ->assertJsonPath('total', 26)
            ->assertJsonCount(10, 'data');
    }

    public function test_user_list_per_page_validation_returns_422(): void
    {
        $admin = $this->createUser('admin', null);
        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/users?per_page=zero');

        $response
            ->assertStatus(422)
            ->assertJsonPath('message', 'Validation failed. Please review the input fields and try again.')
            ->assertJsonPath('errors.per_page.0', 'per_page must be a positive number (for example: 10) or the word "all".');
    }

    public function test_non_admin_cannot_list_users(): void
    {
        $manager = $this->createUser('manager', $this->departmentA->id);
        Sanctum::actingAs($manager);

        $response = $this->getJson('/api/v1/users');

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
    }

    public function test_admin_can_list_users_without_pagination_using_all_per_page(): void
    {
        $admin = $this->createUser('admin', null);
        User::factory()->count(5)->create([
            'role' => 'employee',
            'department_id' => $this->departmentA->id,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/users?per_page=all');

        $response
            ->assertOk()
            ->assertJsonCount(6)
            ->assertJsonMissingPath('current_page');
    }

    public function test_admin_can_create_user(): void
    {
        $admin = $this->createUser('admin', null);
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/v1/users', [
            'name' => 'New Manager',
            'email' => 'new.manager@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'manager',
            'department_id' => $this->departmentA->id,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('message', 'User created successfully.')
            ->assertJsonPath('user.name', 'New Manager')
            ->assertJsonPath('user.role', 'manager')
            ->assertJsonPath('user.department_id', $this->departmentA->id);

        $createdUser = User::where('email', 'new.manager@example.com')->firstOrFail();

        $this->assertTrue(Hash::check('password123', $createdUser->password));
    }

    public function test_non_admin_cannot_create_user(): void
    {
        $manager = $this->createUser('manager', $this->departmentA->id);
        Sanctum::actingAs($manager);

        $response = $this->postJson('/api/v1/users', [
            'name' => 'Blocked User',
            'email' => 'blocked.user@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'employee',
            'department_id' => $this->departmentA->id,
        ]);

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
    }

    public function test_create_user_validates_department_role_rules_and_unique_email(): void
    {
        $admin = $this->createUser('admin', null, 'Admin', 'admin@example.com');
        Sanctum::actingAs($admin);

        $managerWithoutDepartment = $this->postJson('/api/v1/users', [
            'name' => 'Manager Without Department',
            'email' => 'manager.without.dept@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'manager',
        ]);

        $managerWithoutDepartment
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['department_id']);

        $adminWithDepartment = $this->postJson('/api/v1/users', [
            'name' => 'Admin With Department',
            'email' => 'admin.with.department@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin',
            'department_id' => $this->departmentA->id,
        ]);

        $adminWithDepartment
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['department_id']);

        $duplicateEmail = $this->postJson('/api/v1/users', [
            'name' => 'Duplicate Email User',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'employee',
            'department_id' => $this->departmentA->id,
        ]);

        $duplicateEmail
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_admin_can_update_user_details_and_password(): void
    {
        $admin = $this->createUser('admin', null);
        $managedUser = $this->createUser('employee', $this->departmentA->id, 'Old Employee', 'old.employee@example.com');

        Sanctum::actingAs($admin);

        $response = $this->patchJson('/api/v1/users/' . $managedUser->id, [
            'name' => 'Updated Employee',
            'email' => 'updated.employee@example.com',
            'role' => 'manager',
            'department_id' => $this->departmentB->id,
            'password' => 'newPassword123',
            'password_confirmation' => 'newPassword123',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'User updated successfully.')
            ->assertJsonPath('user.name', 'Updated Employee')
            ->assertJsonPath('user.role', 'manager')
            ->assertJsonPath('user.department_id', $this->departmentB->id);

        $managedUser->refresh();

        $this->assertSame('updated.employee@example.com', $managedUser->email);
        $this->assertTrue(Hash::check('newPassword123', $managedUser->password));
    }

    public function test_non_admin_cannot_update_user(): void
    {
        $manager = $this->createUser('manager', $this->departmentA->id);
        $managedUser = $this->createUser('employee', $this->departmentA->id);

        Sanctum::actingAs($manager);

        $response = $this->patchJson('/api/v1/users/' . $managedUser->id, [
            'name' => 'Hacked Name',
        ]);

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'You do not have permission to perform this action.');
    }

    public function test_admin_can_delete_user_without_documents(): void
    {
        $admin = $this->createUser('admin', null);
        $managedUser = $this->createUser('employee', $this->departmentA->id);

        Sanctum::actingAs($admin);

        $response = $this->deleteJson('/api/v1/users/' . $managedUser->id);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'User deleted successfully.');

        $this->assertDatabaseMissing('users', ['id' => $managedUser->id]);
    }

    public function test_admin_cannot_delete_own_account(): void
    {
        $admin = $this->createUser('admin', null);
        Sanctum::actingAs($admin);

        $response = $this->deleteJson('/api/v1/users/' . $admin->id);

        $response
            ->assertStatus(422)
            ->assertJsonPath('message', 'You cannot delete your own account.');
    }

    public function test_admin_cannot_delete_user_with_documents(): void
    {
        $admin = $this->createUser('admin', null);
        $managedUser = $this->createUser('manager', $this->departmentA->id);

        $this->createDocumentForUser($managedUser, $this->departmentA->id);

        Sanctum::actingAs($admin);

        $response = $this->deleteJson('/api/v1/users/' . $managedUser->id);

        $response
            ->assertStatus(409)
            ->assertJsonPath('message', 'User cannot be deleted because they are associated with existing documents.');

        $this->assertDatabaseHas('users', ['id' => $managedUser->id]);
    }

    private function createUser(
        string $role,
        ?int $departmentId,
        ?string $name = null,
        ?string $email = null,
    ): User {
        return User::factory()->create([
            'name' => $name ?? fake()->name(),
            'email' => $email ?? fake()->unique()->safeEmail(),
            'role' => $role,
            'department_id' => $departmentId,
        ]);
    }

    private function createDocumentForUser(User $user, int $departmentId): Document
    {
        $category = DocumentCategory::create([
            'title' => 'Policy ' . Str::uuid(),
            'description' => 'Policy documents',
        ]);

        return Document::create([
            'title' => 'Managed User Document',
            'description' => 'Linked document',
            'file_name' => 'managed-user-document.pdf',
            'file_path' => 'documents/' . Str::uuid() . '.pdf',
            'file_type' => 'pdf',
            'file_size' => 1200,
            'category_id' => $category->id,
            'department_id' => $departmentId,
            'uploaded_by' => $user->id,
            'access_level' => 'public',
            'download_count' => 0,
        ]);
    }
}
