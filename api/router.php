<?php
/**
 * AdMindAI - Vercel Serverless PHP Router
 * Routes non-/api/*.php requests safely through Vercel's /api runtime.
 */

$route = $_GET['__route'] ?? 'index.php';
$route = ltrim(str_replace('\\', '/', $route), '/');
if ($route === '') {
    $route = 'index.php';
}

// Prevent directory traversal
if (strpos($route, '..') !== false || substr($route, -4) !== '.php') {
    http_response_code(404);
    echo '404 Not Found';
    exit;
}

// Allowlist of routable directories/files
$allowed = (
    $route === 'index.php' ||
    $route === 'database/install.php' ||
    preg_match('#^(auth|dashboard|admin)/[a-zA-Z0-9_-]+\.php$#', $route) === 1
);

$rootDir    = dirname(__DIR__);
$targetFile = $rootDir . '/' . $route;

if (!$allowed || !is_file($targetFile)) {
    http_response_code(404);
    echo '404 Not Found';
    exit;
}

unset($_GET['__route']);
chdir(dirname($targetFile));
require $targetFile;
