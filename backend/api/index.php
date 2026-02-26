<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Vercel only allows writing to /tmp/.
$storagePath = '/tmp/storage';

// Ensure the necessary directories exist in /tmp/ for Laravel internals
$dirs = [
    $storagePath . '/framework/views',
    $storagePath . '/framework/cache',
    $storagePath . '/framework/sessions',
    $storagePath . '/app',
    $storagePath . '/logs'
];

foreach ($dirs as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}

// Register the Composer autoloader...
require __DIR__ . '/../vendor/autoload.php';

// Bootstrap Laravel
/** @var Application $app */
$app = require __DIR__ . '/../bootstrap/app.php';

// Override storage path for the Vercel read-only environment
$app->useStoragePath($storagePath);

// Handle the incoming request
$app->handleRequest(Request::capture());
