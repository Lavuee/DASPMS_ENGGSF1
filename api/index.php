<?php
// Vercel entry point: every request (except /assets) comes here and is
// handed to the matching PHP page, the same way Apache did with XAMPP.
$root = realpath(__DIR__ . '/..');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = '/' . ltrim(rawurldecode($path), '/');

if ($path === '/') {
    $path = '/index.php';
}

// Only these files may be opened from the browser.
$allowed = '#^/(index\.php|error\.php|views/.+\.php|controllers/.+\.php|webhooks/.+\.php)$#';
$file = realpath($root . $path);

if (!preg_match($allowed, $path) || !$file || strpos($file, $root) !== 0 || !is_file($file)) {
    http_response_code(404);
    $_GET['code'] = 404;
    $file = $root . '/error.php';
}

$_SERVER['DOCUMENT_ROOT']   = $root;
$_SERVER['SCRIPT_FILENAME'] = $file;
$_SERVER['SCRIPT_NAME']     = $_SERVER['PHP_SELF'] = str_replace('\\', '/', substr($file, strlen($root)));
chdir(dirname($file));
require $file;