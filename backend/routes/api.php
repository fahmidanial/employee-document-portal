<?php

use App\Http\Controllers\Api\V1\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    // Public routes
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    // Protected routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/user', [AuthController::class, 'user']);

        Route::get('documents/{document}/download', [\App\Http\Controllers\Api\V1\DocumentController::class, 'download']);
        Route::apiResource('documents', \App\Http\Controllers\Api\V1\DocumentController::class);

        // Master Data
        Route::get('departments', [\App\Http\Controllers\Api\V1\DepartmentController::class, 'index']);
        Route::get('categories', [\App\Http\Controllers\Api\V1\DocumentCategoryController::class, 'index']);
    });
});
