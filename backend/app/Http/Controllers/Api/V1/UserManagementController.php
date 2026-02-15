<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreManagedUserRequest;
use App\Http\Requests\Api\V1\UpdateManagedUserRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserManagementController extends Controller
{
    public function index(Request $request)
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'per_page' => ['nullable', 'regex:/^(all|[1-9][0-9]*)$/'],
        ], [
            'per_page.regex' => 'per_page must be a positive number (for example: 10) or the word "all".',
        ]);

        $query = User::query()
            ->with('department')
            ->orderBy('name');

        $perPage = $validated['per_page'] ?? 20;

        if ($perPage === 'all') {
            return response()->json($query->get(), 200);
        }

        $perPageValue = min(max((int) $perPage, 1), 100);
        $users = $query->paginate($perPageValue);

        return response()->json($users, 200);
    }

    public function store(StoreManagedUserRequest $request)
    {
        $validated = $request->validated();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'department_id' => $validated['department_id'] ?? null,
        ]);

        return response()->json([
            'message' => 'User created successfully.',
            'user' => $user->load('department'),
        ], 201);
    }

    public function update(UpdateManagedUserRequest $request, User $managedUser)
    {
        $validated = $request->validated();

        if (array_key_exists('password', $validated)) {
            $validated['password'] = Hash::make($validated['password']);
        }

        $managedUser->update($validated);

        return response()->json([
            'message' => 'User updated successfully.',
            'user' => $managedUser->fresh()->load('department'),
        ], 200);
    }

    public function destroy(Request $request, User $managedUser)
    {
        $this->ensureAdmin($request);

        if ($managedUser->id === $request->user()->id) {
            return response()->json([
                'message' => 'You cannot delete your own account.',
            ], 422);
        }

        if ($managedUser->documents()->exists()) {
            return response()->json([
                'message' => 'User cannot be deleted because they are associated with existing documents.',
            ], 409);
        }

        $managedUser->delete();

        return response()->json([
            'message' => 'User deleted successfully.',
        ], 200);
    }

    private function ensureAdmin(Request $request): void
    {
        if (!$request->user()?->isAdmin()) {
            throw new AuthorizationException();
        }
    }
}
