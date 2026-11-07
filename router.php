<?php
/**
 * Router for PHP's built-in server (development only).
 * In production the same rules live in the nginx config: serve real files,
 * send /php/api/* to the matching script, and everything else to index.php.
 */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . '/public' . $path;

if ($path !== '/' && is_file($file)) {
    return false; // let the built-in server serve static files and API scripts
}

require __DIR__ . '/public/index.php';
