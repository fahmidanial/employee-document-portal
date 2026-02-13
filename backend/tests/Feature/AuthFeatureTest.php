<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_successfully(): void
    {
        $department = Department::create(['name' => 'Finance']);

        $response = $this->postJson('/api/v1/register', [
            'name' => 'New Employee',
            'email' => 'new.employee@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'department_id' => $department->id,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('message', 'User registered successfully')
            ->assertJsonPath('user.name', 'New Employee')
            ->assertJsonPath('user.email', 'new.employee@example.com')
            ->assertJsonPath('user.department_id', $department->id)
            ->assertJsonStructure([
                'user' => ['id', 'name', 'email', 'department_id'],
                'token',
            ]);

        $user = User::where('email', 'new.employee@example.com')->first();

        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('password123', $user->password));
        $this->assertSame('employee', $user->role);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => User::class,
        ]);
    }

    public function test_user_can_login_successfully(): void
    {
        $user = User::factory()->create([
            'name' => 'Manager User',
            'email' => 'manager.user@example.com',
            'password' => Hash::make('password123'),
            'role' => 'manager',
        ]);

        $response = $this->postJson('/api/v1/login', [
            'email' => 'manager.user@example.com',
            'password' => 'password123',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Login successful')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonStructure([
                'user' => ['id', 'name', 'email', 'role'],
                'token',
            ]);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => User::class,
        ]);
    }

    public function test_user_can_logout_and_revoke_current_token(): void
    {
        $user = User::factory()->create([
            'role' => 'employee',
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $response = $this
            ->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/logout');

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Logged out successfully');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_user_can_update_password_with_correct_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('currentPass123'),
        ]);

        Sanctum::actingAs($user);

        $response = $this->patchJson('/api/v1/user/password', [
            'current_password' => 'currentPass123',
            'password' => 'newPass456',
            'password_confirmation' => 'newPass456',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Password updated successfully.');

        $user->refresh();

        $this->assertTrue(Hash::check('newPass456', $user->password));
    }

    public function test_user_cannot_update_password_with_invalid_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('currentPass123'),
        ]);

        Sanctum::actingAs($user);

        $response = $this->patchJson('/api/v1/user/password', [
            'current_password' => 'wrongCurrentPass',
            'password' => 'newPass456',
            'password_confirmation' => 'newPass456',
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonPath('message', 'Validation failed. Please review the input fields and try again.')
            ->assertJsonPath('errors.current_password.0', 'Current password is incorrect.');

        $user->refresh();

        $this->assertTrue(Hash::check('currentPass123', $user->password));
    }
}
