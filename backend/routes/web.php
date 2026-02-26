<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'status' => 'online',
        'message' => 'Employee Document Portal API',
        'version' => '1.0.0'
    ]);
});

// Failsafe for frontend hitting /login instead of /api/v1/login
Route::match(['get', 'post'], '/login', function () {
    return response()->json([
        'message' => 'Endpoint moved to /api/v1/login. Please update your frontend environment variables.',
        'error' => 'Endpoint Mismatch'
    ], 404);
});
