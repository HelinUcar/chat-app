<?php

declare(strict_types=1);

/**
 * Router for PHP built-in server: forwards all non-static requests to the Slim entry point.
 * Static files (existing files inside public/) are served as-is by the built-in server.
 *
 * Path-traversal guard: realpath() ensures the resolved path stays inside public/.
 */
$requestedPath = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

if ($requestedPath !== '/' && $requestedPath !== '') {
    $publicDir = realpath(__DIR__);
    $resolved  = realpath(__DIR__ . $requestedPath);

    if (
        $resolved !== false
        && $publicDir !== false
        && str_starts_with($resolved, $publicDir . DIRECTORY_SEPARATOR)
        && is_file($resolved)
    ) {
        return false; // let built-in server handle the static file
    }
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/index.php';
