<?php
declare(strict_types=1);

chdir(dirname(__DIR__));
require __DIR__ . '/../includes/functions.php';

define('LABPRESS_LANG_PREFIX', '/zh');
define('LABPRESS_LOCALE_FROM_PATH', 'zh_CN');
$_SERVER['REQUEST_URI'] = '/zh/projects?x=1&lang=en_US';
$_SERVER['HTTP_HOST'] = '127.0.0.1:8097';
$_SERVER['REQUEST_METHOD'] = 'GET';

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures[] = $label;
    }
};

$check(lp_current_path_without_prefix() === '/projects', 'path prefix is stripped');
$check(lp_query_without_lang() === ['x' => '1'], 'lang is removed and other query params are kept');
$check(lp_url_for_lang('en_US') === '/en/projects?x=1', 'language switch uses a URL prefix and keeps query');
$check(lp_language_url('zh_CN', '/news', ['page' => 2]) === '/zh/news?page=2', 'language URL keeps explicit query');
$check(lp_normalize_front_path('/projects.php') === '/projects', 'front page PHP suffix is normalized');
$check(lp_localized_url('/projects.php') === '/zh/projects', 'internal root URL gets the current prefix');
$check(lp_localized_url('/admin/index.php?view=plugins') === '/admin/index.php?view=plugins', 'admin URLs stay unprefixed');
$check(lp_localized_url('https://example.com/projects') === 'https://example.com/projects', 'external URLs stay untouched');
$check(lp_html_base() === '<base href="/zh/">', 'language base href is emitted');
$check(getLocale() === 'zh_CN', 'path locale wins over cookie');

$seo = lp_seo_meta();
$check(str_contains($seo, 'rel="canonical" href="http://127.0.0.1:8097/zh/projects?x=1"'), 'canonical keeps query and prefix');
$check(str_contains($seo, 'hreflang="en-US" href="http://127.0.0.1:8097/en/projects?x=1"'), 'hreflang links the translated path');
$check(str_contains($seo, 'property="og:locale" content="zh_CN"'), 'og:locale follows the current locale');
$check(str_contains($seo, 'hreflang="x-default"'), 'x-default is emitted');

\LabPress\Routing\Router::setBasePath('/sub');
$check(lp_language_url('zh_CN', '/news') === '/sub/zh/news', 'language URL includes deployment base path');
$check(lp_html_base() === '<base href="/sub/zh/">', 'base href includes deployment base path');
\LabPress\Routing\Router::setBasePath('');

if ($failures !== []) {
    fwrite(STDERR, 'LANGUAGE URL FAIL (' . count($failures) . '/' . $checks . ")\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . "\n");
    }
    exit(1);
}
echo 'LANGUAGE URL OK (' . $checks . " checks)\n";
