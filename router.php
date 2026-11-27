<?php
declare(strict_types=1);

/**
 * Front controller for plugin routes.
 *
 * Apache/Nginx should send only paths that do not map to a real file here;
 * existing PHP pages, assets and uploads keep being served directly. This keeps
 * v1.4 routing additive instead of forcing a full template rewrite.
 */

$requestPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . rawurldecode($requestPath);
    if (is_file($file)) {
        return false;
    }
    if (is_dir($file) && is_file(rtrim($file, '/') . '/index.php')) {
        return false;
    }
}

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/routes.php';

$root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? __DIR__));
$script = realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? (__DIR__ . '/router.php')));
$basePath = '';
if ($root !== false && $script !== false && str_starts_with($script, $root)) {
    $basePath = str_replace('\\', '/', substr(dirname($script), strlen($root)));
} else {
    $basePath = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/router.php'))), '/');
}
$basePath = '/' . trim($basePath, '/');
if ($basePath === '/') {
    $basePath = '';
}
\LabPress\Routing\Router::setBasePath($basePath);

if (!headers_sent()) {
    header('X-Request-Id: ' . \LabPress\Support\Logger::requestId());
}

$request = \LabPress\Http\Request::fromGlobals($basePath);
\LabPress\Routing\Router::dispatch($request);
