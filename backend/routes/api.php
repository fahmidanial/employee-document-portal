<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DocumentCategoryController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\UserManagementController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Failsafe for missing v1 prefix
Route::match(['get', 'post'], '/login', function () {
    return response()->json([
        'message' => 'Endpoint moved to /api/v1/login. Please update your frontend environment variables to hit the versioned API.',
        'error' => 'Endpoint Mismatch (Missing v1)'
    ], 404);
});

Route::prefix('v1')->group(function () {
    // Public routes
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

    // Protected routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/user', [AuthController::class, 'user']);
        Route::patch('/user/password', [AuthController::class, 'updatePassword']);

        Route::get('/dashboard/stats', [DashboardController::class, 'stats']);
        Route::get('/dashboard/activities', [DashboardController::class, 'activities']);

        Route::post('documents/bulk', [DocumentController::class, 'bulkStore']);
        Route::patch('documents/{document}/approve', [DocumentController::class, 'approve']);
        Route::patch('documents/{document}/reject', [DocumentController::class, 'reject']);
        Route::post('documents/{document}/versions', [DocumentController::class, 'storeVersion']);
        Route::get('documents/{document}/versions/{version}/preview', [DocumentController::class, 'previewVersion']);
        Route::get('documents/{document}/versions/{version}/download', [DocumentController::class, 'downloadVersion']);
        Route::delete('documents/{document}/versions/{version}', [DocumentController::class, 'destroyVersion']);
        Route::get('documents/{document}/download', [DocumentController::class, 'download']);
        Route::get('documents/{document}/preview', [DocumentController::class, 'preview']);
        Route::apiResource('documents', DocumentController::class);

        // Master Data
        Route::get('departments', [DepartmentController::class, 'index']);
        Route::get('categories', [DocumentCategoryController::class, 'index']);
        Route::post('categories', [DocumentCategoryController::class, 'store']);
        Route::patch('categories/{category}', [DocumentCategoryController::class, 'update']);
        Route::delete('categories/{category}', [DocumentCategoryController::class, 'destroy']);

        // Admin User Management
        Route::get('users', [UserManagementController::class, 'index']);
        Route::post('users', [UserManagementController::class, 'store']);
        Route::patch('users/{managedUser}', [UserManagementController::class, 'update']);
        Route::delete('users/{managedUser}', [UserManagementController::class, 'destroy']);
    });
});
