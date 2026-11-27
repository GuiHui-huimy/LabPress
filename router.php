<?php
declare(strict_types=1);

/**
 * Front controller for plugin routes and language-prefixed front pages.
 *
 * Apache/Nginx should send only paths that do not map to a real file here;
 * existing PHP pages, assets and uploads keep being served directly. A
 * `/zh/...` or `/en/...` request is mapped to the same root page, with the
 * language prefix exposed to the i18n layer.
 */

$requestPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
$requestPath = '/' . ltrim(rawurldecode($requestPath), '/');

$root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? __DIR__));
$appRoot = realpath(__DIR__);
$basePath = '';
if ($root !== false && $appRoot !== false && str_starts_with($appRoot, $root)) {
    $basePath = str_replace('\\', '/', substr($appRoot, strlen($root)));
}
$basePath = '/' . trim($basePath, '/');
if ($basePath === '/') {
    $basePath = '';
}
if ($basePath !== '' && ($requestPath === $basePath || str_starts_with($requestPath, $basePath . '/'))) {
    $requestPath = substr($requestPath, strlen($basePath));
    if ($requestPath === '') {
        $requestPath = '/';
    }
}

$languageMap = [];
foreach (glob(__DIR__ . '/languages/*', GLOB_ONLYDIR) ?: [] as $dir) {
    $folder = basename($dir);
    $metaFile = $dir . '/locale.json';
    $meta = is_file($metaFile) ? json_decode((string)file_get_contents($metaFile), true) : null;
    $locale = is_array($meta) && !empty($meta['locale']) ? (string)$meta['locale'] : $folder;
    $prefix = strtolower((string)explode('_', str_replace('-', '_', $locale))[0]);
    if (preg_match('/^[a-z]{2,3}$/', $prefix)) {
        $languageMap[$prefix] = $locale;
    }
}

$segments = explode('/', trim($requestPath, '/'));
$langCode = $segments[0] ?? '';
$prefixed = $langCode !== '' && isset($languageMap[$langCode]);
$prefix = $prefixed ? '/' . $langCode : '';
$locale = $prefixed ? $languageMap[$langCode] : '';
$frontPage = '';
$frontPages = [
    'index' => 'index.php',
    'projects' => 'projects.php',
    'project-detail' => 'project-detail.php',
    'news' => 'news.php',
    'news-detail' => 'news-detail.php',
    'publications' => 'publications.php',
    'tools' => 'tools.php',
    'tool-detail' => 'tool-detail.php',
    'category' => 'category.php',
];

if ($prefixed) {
    define('LABPRESS_LANG_PREFIX', $prefix);
    define('LABPRESS_LOCALE_FROM_PATH', $locale);
    $_GET['lang'] = $locale;

    $rest = ltrim(substr($requestPath, strlen($prefix)), '/');

    // Serve language-prefixed static assets from the root directories.
    if (preg_match('#^(assets|images|uploads)/#', $rest)) {
        $root = realpath(__DIR__);
        $file = realpath(__DIR__ . '/' . $rest);
        $allowedRoots = [];
        foreach (['assets', 'images', 'uploads'] as $dirName) {
            $dir = realpath(__DIR__ . '/' . $dirName);
            if ($dir !== false) {
                $allowedRoots[] = $dir . DIRECTORY_SEPARATOR;
            }
        }
        $allowed = $root !== false && $file !== false && str_starts_with($file, $root . DIRECTORY_SEPARATOR);
        if ($allowed) {
            $matchedRoot = false;
            foreach ($allowedRoots as $allowedRoot) {
                if (str_starts_with($file, $allowedRoot)) {
                    $matchedRoot = true;
                    break;
                }
            }
            $allowed = $matchedRoot;
        }
        if ($allowed && is_file($file)) {
            $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $mimeMap = [
                'css' => 'text/css; charset=utf-8',
                'js' => 'application/javascript; charset=utf-8',
                'json' => 'application/json; charset=utf-8',
                'svg' => 'image/svg+xml',
                'png' => 'image/png',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'gif' => 'image/gif',
                'webp' => 'image/webp',
                'ico' => 'image/x-icon',
                'woff' => 'font/woff',
                'woff2' => 'font/woff2',
                'ttf' => 'font/ttf',
                'otf' => 'font/otf',
                'pdf' => 'application/pdf',
                'mp4' => 'video/mp4',
            ];
            $mime = $mimeMap[$extension]
                ?? (function_exists('mime_content_type') ? (string)mime_content_type($file) : 'application/octet-stream');
            header('Content-Type: ' . ($mime !== '' ? $mime : 'application/octet-stream'));
            header('Content-Length: ' . (string)filesize($file));
            readfile($file);
            exit;
        }
        http_response_code(404);
        exit;
    }

    $page = trim($rest, '/');
    if ($page === '' || $page === 'index' || $page === 'index.php') {
        $frontPage = 'index.php';
    } elseif (preg_match('#^([a-z0-9-]+)(?:\.php)?$#', $page, $matches) && isset($frontPages[$matches[1]])) {
        $frontPage = $frontPages[$matches[1]];
    }
}

if (PHP_SAPI === 'cli-server' && !$prefixed) {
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

// Old `?lang=` links keep working, but only on public GET requests.
$requestMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$isPrivatePath = (bool)preg_match('#^/(admin|api|install|storage)(/|$)#', $requestPath);
if (!$prefixed && !$isPrivatePath && isset($_GET['lang']) && is_string($_GET['lang'])) {
    $legacyLocale = (string)$_GET['lang'];
    if (in_array($legacyLocale, $languageMap, true) && in_array($requestMethod, ['GET', 'HEAD'], true)) {
        $target = lp_language_url($legacyLocale, lp_normalize_front_path($requestPath), lp_query_without_lang());
        header('Location: ' . $target, true, 301);
        exit;
    }
}

// A pretty old front path (e.g. /projects) redirects to the default locale.
if (!$prefixed && $frontPage === '' && in_array($requestMethod, ['GET', 'HEAD'], true)) {
    $page = trim($requestPath, '/');
    if ($page !== '' && preg_match('#^([a-z0-9-]+)$#', $page, $matches) && isset($frontPages[$matches[1]])) {
        $defaultLocale = (string)\LabPress::config('language', 'zh_CN');
        $target = lp_language_url($defaultLocale, '/' . $matches[1], lp_query_without_lang());
        header('Location: ' . $target, true, 301);
        exit;
    }
}

\LabPress\Routing\Router::setBasePath($basePath);
if ($prefixed) {
    \LabPress\Routing\Router::setLanguagePrefix($prefix);
}

if (!headers_sent()) {
    header('X-Request-Id: ' . \LabPress\Support\Logger::requestId());
}

if ($frontPage !== '') {
    chdir(__DIR__);
    require __DIR__ . '/' . $frontPage;
    exit;
}

$request = \LabPress\Http\Request::fromGlobals($basePath);
\LabPress\Routing\Router::dispatch($request);
