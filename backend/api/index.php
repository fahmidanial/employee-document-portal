<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

// Vercel only allows writing to /tmp/.
$storagePath = '/tmp/storage';

// Ensure the necessary directories exist in /tmp/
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

// Register composer autoloader
require __DIR__ . '/../vendor/autoload.php';

// Bootstrap Laravel
/** @var Application $app */
$app = require __DIR__ . '/../bootstrap/app.php';

// Override storage path for Vercel
$app->useStoragePath($storagePath);

// Handle the request
$app->handleRequest(Request::capture());
