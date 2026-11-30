<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/hooks.php';
require_once __DIR__ . '/labpress.php';

// ==================== 输出与请求助手（v1.1.1） ====================

/**
 * HTML 转义输出助手
 */
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * 会话 Cookie 由 includes/bootstrap.php 统一设置（HttpOnly/SameSite/Secure）。
 * v1.2.0 起不再在函数库里二次 setcookie，避免把 Secure 覆盖掉。
 */

/**
 * 生成 <html> 标签的 lang / dir 属性（跟随当前 locale）
 */
function lp_html_lang_attr() {
    $locale = getLocale();
    $lang = str_replace('_', '-', $locale);
    $dir = 'ltr';
    foreach (getAvailableLanguages() as $item) {
        if (($item['locale'] ?? '') === $locale && !empty($item['direction'])) {
            $dir = $item['direction'];
            break;
        }
    }
    return 'lang="' . e($lang) . '" dir="' . e($dir) . '"';
}

/**
 * 在当前 URL 上合并查询参数（保留 id / category / page 等）
 */
function lp_url_with_params(array $overrides = []) {
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    $path = strtok($uri, '?');
    if ($path === false || $path === '') {
        $path = '/';
    }
    $query = [];
    $qs = parse_url($uri, PHP_URL_QUERY);
    if ($qs) {
        parse_str($qs, $query);
    }
    foreach ($overrides as $key => $value) {
        if ($value === null) {
            unset($query[$key]);
        } else {
            $query[$key] = $value;
        }
    }
    $qs = http_build_query($query);
    return $path . ($qs !== '' ? '?' . $qs : '');
}

/**
 * 语言切换 URL：保留当前路径与查询串，改成 /{prefix}/... 形式。
 */
function lp_url_for_lang($locale) {
    return lp_language_url((string)$locale, null, lp_query_without_lang());
}

/**
 * 后台语言切换 URL：保留当前后台路径与查询串，只把 lang 参数换掉。
 * 后台不使用语言前缀，避免 /zh/admin/... 这类地址进入前台 router。
 */
function lp_admin_url_for_lang(string $locale): string
{
    $path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/admin/index.php'), PHP_URL_PATH) ?: '/admin/index.php');
    $base = class_exists(\LabPress\Routing\Router::class) ? \LabPress\Routing\Router::basePath() : '';
    if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
        $path = substr($path, strlen($base));
        if ($path === '') {
            $path = '/admin/index.php';
        }
    }
    $prefix = lp_current_prefix();
    if ($prefix !== '' && ($path === $prefix . '/admin' || str_starts_with($path, $prefix . '/admin/'))) {
        $path = substr($path, strlen($prefix));
    }
    if (!preg_match('#^/admin(/|$)#', $path)) {
        $path = '/admin/index.php';
    }
    $query = $_GET;
    unset($query['lang']);
    $query['lang'] = $locale;
    return $path . '?' . http_build_query($query);
}

/**
 * Locale folder -> URL prefix. `zh_CN` becomes `zh`, `en_US` becomes `en`.
 */
function lp_locale_prefix(string $locale): string
{
    $locale = str_replace('-', '_', trim($locale));
    $first = explode('_', $locale)[0] ?? '';
    $prefix = strtolower((string)preg_replace('/[^A-Za-z0-9]/', '', $first));
    return $prefix;
}

/**
 * @return array<string,string> URL prefix => locale
 */
function lp_language_prefix_map(): array
{
    $map = [];
    foreach (getAvailableLanguages() as $language) {
        $locale = (string)($language['locale'] ?? '');
        $prefix = (string)($language['url_prefix'] ?? lp_locale_prefix($locale));
        if ($locale !== '' && $prefix !== '') {
            $map[$prefix] = $locale;
        }
    }
    return $map;
}

function lp_path_locale(): string
{
    return defined('LABPRESS_LOCALE_FROM_PATH') ? (string)LABPRESS_LOCALE_FROM_PATH : '';
}

function lp_current_prefix(): string
{
    return defined('LABPRESS_LANG_PREFIX') ? (string)LABPRESS_LANG_PREFIX : '';
}

function lp_current_path_without_prefix(): string
{
    $path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    $base = class_exists(\LabPress\Routing\Router::class) ? \LabPress\Routing\Router::basePath() : '';
    if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
        $path = substr($path, strlen($base));
    }
    $prefix = lp_current_prefix();
    if ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix . '/'))) {
        $path = substr($path, strlen($prefix));
    }
    return lp_normalize_front_path($path === '' ? '/' : $path);
}

function lp_normalize_front_path(string $path): string
{
    $path = '/' . ltrim($path, '/');
    if ($path === '/index.php') {
        return '/';
    }
    $frontPages = ['index', 'projects', 'project-detail', 'news', 'news-detail', 'publications', 'tools', 'tool-detail', 'category'];
    if (preg_match('#^/([a-z0-9-]+)\.php$#', $path, $matches) && in_array($matches[1], $frontPages, true)) {
        return $matches[1] === 'index' ? '/' : '/' . $matches[1];
    }
    if ($path !== '/' && str_ends_with($path, '/')) {
        $path = rtrim($path, '/');
    }
    return $path;
}

/**
 * @return array<string,mixed>
 */
function lp_query_without_lang(): array
{
    $query = [];
    $qs = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_QUERY) ?? '');
    if ($qs !== '') {
        parse_str($qs, $query);
    }
    unset($query['lang']);
    return $query;
}

/**
 * @param array<string,mixed> $query
 */
function lp_language_url(string $locale, ?string $path = null, array $query = []): string
{
    $prefix = lp_locale_prefix($locale);
    if ($prefix === '') {
        return '/';
    }
    $path = $path ?? lp_current_path_without_prefix();
    $path = lp_normalize_front_path($path);
    $base = class_exists(\LabPress\Routing\Router::class) ? \LabPress\Routing\Router::basePath() : '';
    $url = $base . '/' . $prefix . ($path === '/' ? '/' : '/' . ltrim($path, '/'));
    $qs = http_build_query($query);
    return $url . ($qs !== '' ? '?' . $qs : '');
}

function lp_current_locale_url(string $path = '/'): string
{
    return lp_language_url(getLocale(), $path, []);
}

/**
 * Prefix an internal root-relative URL with the current language. Admin, API
 * and static paths stay unprefixed.
 */
function lp_localized_url(string $url): string
{
    $url = trim($url);
    if ($url === '' || str_starts_with($url, '#') || str_starts_with($url, '?')
        || preg_match('#^(https?:)?//#i', $url) || str_starts_with($url, 'mailto:')) {
        return $url;
    }
    $parts = parse_url($url);
    if ($parts === false) {
        return $url;
    }
    $path = (string)($parts['path'] ?? '/');
    $base = class_exists(\LabPress\Routing\Router::class) ? \LabPress\Routing\Router::basePath() : '';
    if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
        $path = substr($path, strlen($base));
        if ($path === '') {
            $path = '/';
        }
    }
    if (preg_match('#^/(admin|api|assets|images|uploads|storage|install)(/|$)#', $path)
        || $path === '/router.php' || $path === '/bootstrap.php') {
        return $url;
    }
    $first = explode('/', ltrim($path, '/'))[0] ?? '';
    if ($first !== '' && array_key_exists($first, lp_language_prefix_map())) {
        return $url;
    }
    $target = lp_language_url(getLocale(), $path === '' ? '/' : $path);
    if (isset($parts['query']) && $parts['query'] !== '') {
        $target .= '?' . $parts['query'];
    }
    if (isset($parts['fragment']) && $parts['fragment'] !== '') {
        $target .= '#' . $parts['fragment'];
    }
    return $target;
}

function lp_html_base(): string
{
    $prefix = lp_current_prefix();
    if ($prefix === '') {
        return '';
    }
    $base = class_exists(\LabPress\Routing\Router::class) ? \LabPress\Routing\Router::basePath() : '';
    return '<base href="' . e($base . $prefix . '/') . '">';
}

function lp_seo_meta(): string
{
    $languages = getAvailableLanguages();
    if ($languages === []) {
        return '';
    }
    $current = getLocale();
    $path = lp_current_path_without_prefix();
    $query = lp_query_without_lang();
    $canonical = lp_language_url($current, $path, $query);
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $absolute = $scheme . '://' . $host . $canonical;

    $lines = [
        '<link rel="canonical" href="' . e($absolute) . '">',
        '<meta property="og:url" content="' . e($absolute) . '">',
        '<meta property="og:locale" content="' . e($current) . '">',
    ];
    foreach ($languages as $language) {
        $locale = (string)($language['locale'] ?? '');
        if ($locale === '') {
            continue;
        }
        $href = $scheme . '://' . $host . lp_language_url($locale, $path, $query);
        $hreflang = str_replace('_', '-', $locale);
        $lines[] = '<link rel="alternate" hreflang="' . e($hreflang) . '" href="' . e($href) . '">';
    }
    $default = (string)(\LabPress::config('language', 'zh_CN'));
    if ($default !== '') {
        $href = $scheme . '://' . $host . lp_language_url($default, $path, $query);
        $lines[] = '<link rel="alternate" hreflang="x-default" href="' . e($href) . '">';
    }
    return implode("\n    ", $lines);
}


/**
 * 是否为写请求
 */
function lp_is_write_request() {
    return in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['POST', 'PUT', 'DELETE', 'PATCH'], true);
}

/**
 * 判断请求是否来自同源（Origin / Referer 任一存在则必须匹配）
 */
function lp_request_is_same_origin() {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host === '') {
        return true;
    }
    $hostNoPort = preg_replace('/:\d+$/', '', $host);
    foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $key) {
        if (empty($_SERVER[$key])) {
            continue;
        }
        $originHost = parse_url($_SERVER[$key], PHP_URL_HOST);
        if (!$originHost) {
            continue;
        }
        if (strcasecmp($originHost, $hostNoPort) !== 0) {
            return false;
        }
    }
    return true;
}

/**
 * 当前会话的 CSRF token（兼容包装，实际由 Guard 管理）
 */
function lp_csrf_token() {
    return \LabPress\Guard::csrfToken();
}

/**
 * 校验 CSRF token
 */
function lp_csrf_verify($token) {
    return \LabPress\Guard::verifyCsrf($token);
}

/**
 * 写操作守卫：带 token 则必须匹配；不带 token 则必须同源。
 * 兼容 v1.1.1 的 API 调用方式。
 */
function lp_guard_write_request() {
    return \LabPress\Guard::guardWriteRequest();
}

/**
 * 递归删除目录（供插件安装失败时回滚使用）
 */
function lp_remove_dir($dir) {
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            lp_remove_dir($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

/**
 * 插件 ZIP 安装入口。v1.3.0 起由 PackageInstaller 负责：
 * ZIP 条目录入检查、staging 解压、manifest 校验、原子替换与失败回滚。
 *
 * 返回 ['success' => bool, 'error' => string, 'slug' => string, 'plugin_info' => array]
 */
function lp_install_plugin_zip($zipPath) {
    $installer = new \LabPress\Plugin\PackageInstaller(__DIR__ . '/..');
    $result = $installer->install((string)$zipPath);
    if (empty($result['ok'])) {
        return ['success' => false, 'error' => (string)($result['error'] ?? '插件安装失败')];
    }

    $manifest = is_array($result['manifest'] ?? null) ? $result['manifest'] : [];
    $pluginInfo = [
        'slug' => (string)($result['slug'] ?? ''),
        'name' => (string)($manifest['name'] ?? ''),
        'description' => (string)($manifest['description'] ?? ''),
        'version' => (string)($manifest['version'] ?? ''),
        'author' => (string)($manifest['author'] ?? ''),
    ];

    return [
        'success' => true,
        'slug' => (string)($result['slug'] ?? ''),
        'plugin_info' => $pluginInfo,
        'legacy' => (bool)($result['legacy'] ?? false),
        'mode' => (string)($result['mode'] ?? 'install'),
    ];
}

/**
 * 获取所有轮播图（按 sort_order 排序）
 */
function getSlides() {
    global $pdo;
    $stmt = $pdo->query("SELECT id, image, title, description FROM slides ORDER BY sort_order ASC");
    return $stmt->fetchAll();
}

/**
 * 获取所有论文成果
 */
function getPublications() {
    global $pdo;
    $stmt = $pdo->query("SELECT title, authors, journal, link FROM publications ORDER BY sort_order ASC");
    return $stmt->fetchAll();
}

/**
 * 获取所有工具列表
 */
function getTools() {
    global $pdo;
    $stmt = $pdo->query("SELECT name, type, icon, description, features, github, website, detail_link FROM tools ORDER BY sort_order ASC");
    return $stmt->fetchAll();
}

/**
 * 获取单个工具的详细信息
 */
function getToolDetail($toolName) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM tool_details WHERE tool_name = ?");
    $stmt->execute([$toolName]);
    $detail = $stmt->fetch();
    if ($detail) {
        // 转换 citation 字段为对象
        $detail['citation'] = [
            'title' => $detail['citation_title'],
            'url'   => $detail['citation_url']
        ];
        unset($detail['citation_title'], $detail['citation_url']);
    }
    return $detail;
}

/**
 * 获取某个工具的所有版本
 */
function getToolVersions($toolName) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT version, date, changes, downloads FROM tool_versions WHERE tool_name = ? ORDER BY date DESC");
    $stmt->execute([$toolName]);
    $versions = $stmt->fetchAll();
    foreach ($versions as &$v) {
        $v['changes'] = json_decode($v['changes'], true) ?? [];
        $v['downloads'] = json_decode($v['downloads'], true) ?? [];
    }
    return $versions;
}

/**
 * 权限检查（用于后台）
 */
function hasPermission($perm) {
    return \LabPress\Guard::hasPermission((string)$perm);
}

function getNews() {
    global $pdo;
    $stmt = $pdo->query("SELECT id, title, summary, image, author, date, link FROM news ORDER BY date DESC, sort_order ASC");
    return $stmt->fetchAll();
}

function getNewsById($id) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM news WHERE id = ?");
    $stmt->execute([$id]);
    $news = $stmt->fetch();
    if ($news) {
        $news['content'] = $news['content'] ?? ''; // 确保 content 不为 null
    }
    return $news;
}

// ========== Markdown 支持 ==========
require_once __DIR__ . '/Parsedown.php';

function markdownToHtml($text) {
    if (empty($text)) return '';
    $parsedown = new Parsedown();
    // 设为 false 允许原始 HTML，设为 true 更安全（只允许 Markdown 生成的标签）
    $parsedown->setSafeMode(false);
    return $parsedown->text($text);
}

function getUsers() {
    global $pdo;
    $stmt = $pdo->query("SELECT id, username, permissions, created_at FROM users ORDER BY created_at DESC");
    return $stmt->fetchAll();
}

function getProjectById($id) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM projects WHERE id = ?");
    $stmt->execute([$id]);
    $proj = $stmt->fetch();
    if ($proj) {
        // 设置所有可能缺失的字段默认值，避免警告
        $defaults = [
            'content' => $proj['summary'] ?? '',
            'github_url' => '',
            'doc_url' => '',
            'external_url' => '',
            'image' => '',
            'featured' => 1,
            'sort_order' => 0,
        ];
        $proj = array_merge($defaults, $proj);
    }
    return $proj;
}


function getProjects($featuredOnly = false, $limit = 0) {
    global $pdo;
    $sql = "SELECT id, title, summary, content, image, category_slug, featured, github_url, doc_url, external_url, sort_order, created_at 
            FROM projects 
            WHERE 1=1";
    if ($featuredOnly) {
        $sql .= " AND featured = 1";
    }
    $sql .= " ORDER BY sort_order ASC, created_at DESC";
    if ($limit > 0) {
        $sql .= " LIMIT " . intval($limit);
    }
    $stmt = $pdo->query($sql);
    return $stmt->fetchAll();
}

function getProjectsByCategory($slug) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT id, title, summary, content, image, category_slug, featured, github_url, doc_url, external_url, sort_order, created_at 
                           FROM projects WHERE category_slug = ? ORDER BY sort_order ASC, created_at DESC");
    $stmt->execute([$slug]);
    return $stmt->fetchAll();
}

// 获取所有分类
function getCategories() {
    global $pdo;
    $stmt = $pdo->query("SELECT slug, name, description, sort_order FROM project_categories ORDER BY sort_order ASC");
    return $stmt->fetchAll();
}

// 获取项目总数（可按分类过滤）
function getProjectsCount($categorySlug = '') {
    global $pdo;
    $sql = "SELECT COUNT(*) FROM projects";
    $params = [];
    if ($categorySlug !== '') {
        $sql .= " WHERE category_slug = ?";
        $params[] = $categorySlug;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

/**
 * 后台首页图表数据：项目分类分布 + 最近 14 天新增趋势。
 * 返回纯数组，视图层再补充文案，便于插件通过过滤器扩展。
 */
function getDashboardChartData() {
    global $pdo;

    $categories = $pdo->query(
        "SELECT c.name, COUNT(p.id) AS total
         FROM project_categories c
         LEFT JOIN projects p ON p.category_slug = c.slug
         GROUP BY c.slug, c.name, c.sort_order
         ORDER BY c.sort_order ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $days = [];
    for ($i = 13; $i >= 0; $i--) {
        $timestamp = strtotime('-' . $i . ' days');
        $key = date('Y-m-d', $timestamp);
        $days[$key] = [
            'label' => date('m-d', $timestamp),
            'news' => 0,
            'projects' => 0,
            'users' => 0,
        ];
    }

    $startDate = date('Y-m-d', strtotime('-13 days'));
    $startDateTime = $startDate . ' 00:00:00';

    $newsRows = $pdo->prepare(
        "SELECT DATE(`date`) AS day, COUNT(*) AS total
         FROM news WHERE `date` >= ? GROUP BY DATE(`date`)"
    );
    $newsRows->execute([$startDate]);
    foreach ($newsRows->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (isset($days[$row['day']])) {
            $days[$row['day']]['news'] = (int)$row['total'];
        }
    }

    foreach ([
        'projects' => "SELECT DATE(`created_at`) AS day, COUNT(*) AS total
                       FROM projects WHERE `created_at` >= ? GROUP BY DATE(`created_at`)",
        'users' => "SELECT DATE(`created_at`) AS day, COUNT(*) AS total
                    FROM users WHERE `created_at` >= ? GROUP BY DATE(`created_at`)",
    ] as $series => $sql) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$startDateTime]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (isset($days[$row['day']])) {
                $days[$row['day']][$series] = (int)$row['total'];
            }
        }
    }

    $trend = [
        'labels' => array_column($days, 'label'),
        'news' => array_column($days, 'news'),
        'projects' => array_column($days, 'projects'),
        'users' => array_column($days, 'users'),
    ];

    return [
        'categories' => array_map(static function (array $row): array {
            return [
                'name' => (string)$row['name'],
                'value' => (int)$row['total'],
            ];
        }, $categories),
        'trend' => $trend,
    ];
}


// 分页获取项目列表（可按分类过滤，按排序和创建时间排序）
function getProjectsPaginated($page = 1, $perPage = 8, $categorySlug = '') {
    global $pdo;
    $offset = ($page - 1) * $perPage;
    $sql = "SELECT id, title, summary, content, image, category_slug, featured, github_url, doc_url, external_url, sort_order, created_at 
            FROM projects";
    $params = [];
    if ($categorySlug !== '') {
        $sql .= " WHERE category_slug = ?";
        $params[] = $categorySlug;
    }
    $sql .= " ORDER BY sort_order ASC, created_at DESC LIMIT ?, ?";
    $params[] = $offset;
    $params[] = $perPage;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * 获取站点配置（所有键值对）
 */
function getSiteConfig() {
    global $pdo;
    $stmt = $pdo->query("SELECT config_key, config_value FROM site_config");
    $config = [];
    while ($row = $stmt->fetch()) {
        $config[$row['config_key']] = $row['config_value'];
    }
    return $config;
}

/**
 * 获取启用的导航菜单（按排序）
 */
function getNavMenus($location = 'header') {
    global $pdo;
    $stmt = $pdo->prepare("SELECT id, title, url, target FROM nav_menu WHERE is_active = 1 AND location = ? ORDER BY sort_order ASC");
    $stmt->execute([$location]);
    return $stmt->fetchAll();
}

/**
 * 获取已启用的插件 slug 列表
 */
function getActivePlugins() {
    if (\LabPress\Config::feature('plugins.manager_v2', true)) {
        return \LabPress\Plugin\Manager::activeSlugs();
    }
    global $pdo;
    $stmt = $pdo->query("SELECT slug FROM plugins WHERE status = 1");
    return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
}

/**
 * 扫描 plugins/ 目录，刷新元数据（不改变启用状态）
 */
function syncPlugins() {
    if (\LabPress\Config::feature('plugins.manager_v2', true)) {
        return \LabPress\Plugin\Manager::discover();
    }
    global $pdo;
    $pluginsDir = __DIR__ . '/../plugins/';
    if (!is_dir($pluginsDir)) return;
    $existingSlugs = $pdo->query("SELECT slug FROM plugins")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $dirs = scandir($pluginsDir);
    foreach ($dirs as $dir) {
        if ($dir === '.' || $dir === '..' || !is_dir($pluginsDir . $dir)) continue;
        $pluginFile = $pluginsDir . $dir . '/plugin.php';
        if (file_exists($pluginFile) && !in_array($dir, $existingSlugs)) {
            $info = [
                'slug' => $dir,
                'name' => $dir,
                'description' => '',
                'version' => '',
                'author' => ''
            ];
            $content = file_get_contents($pluginFile);
            if (preg_match('/Plugin Name:\s*(.+)/i', $content, $m)) $info['name'] = trim($m[1]);
            if (preg_match('/Description:\s*(.+)/i', $content, $m)) $info['description'] = trim($m[1]);
            if (preg_match('/Version:\s*(.+)/i', $content, $m)) $info['version'] = trim($m[1]);
            if (preg_match('/Author:\s*(.+)/i', $content, $m)) $info['author'] = trim($m[1]);
            $stmt = $pdo->prepare("INSERT INTO plugins (slug, name, description, version, author, status) VALUES (?,?,?,?,?,0)");
            $stmt->execute([$info['slug'], $info['name'], $info['description'], $info['version'], $info['author']]);
        }
    }
}

/**
 * 加载所有已启用的插件（执行 plugin.php）
 */
function loadPlugins() {
    if (\LabPress\Config::feature('plugins.manager_v2', true)) {
        \LabPress\Plugin\Manager::boot();
        return;
    }
    $activeSlugs = getActivePlugins();
    $pluginsDir = __DIR__ . '/../plugins/';
    foreach ($activeSlugs as $slug) {
        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', $slug);
        $pluginFile = $pluginsDir . $slug . '/plugin.php';
        if (file_exists($pluginFile)) {
            require_once $pluginFile;
        }
    }
}

/**
 * 生成全站统一的页面标题
 * @param string $title  页面主标题
 * @param string $suffix 页面后缀（如“新闻详情”“项目列表”）
 * @return string
 */
function getFullTitle($pageTitle = '', $suffix = '') {
    $config = getSiteConfig();
    $siteTitle = $config['site_title'] ?? 'HUI-MY.LAB';
    $format = $config['title_format'] ?? '{page} - {site}';
    
    // 构建页面部分
    $pagePart = $pageTitle;
    if ($suffix) {
        $pagePart .= ' - ' . $suffix;
    }
    
    // 替换模板变量
    $full = str_replace(['{page}', '{site}'], [$pagePart, $siteTitle], $format);
    
    // 允许插件修改
    return LabPress_Hooks::applyFilters('page_title_full', $full, $pageTitle, $suffix);
}

/**
 * 获取当前语言代码
 * 前台优先级：URL 参数 > Cookie > 系统配置
 * 后台：默认站点语言，允许 admin_locale 过滤器接管（插件可选）
 */
function getLocale() {
    $available = getAvailableLanguages();
    $availLocales = array_column($available, 'locale');
    $defaultLocale = LabPress::config('language', 'zh_CN');

    // 路径前缀由 router.php 解析，优先级高于 Cookie。
    if (defined('LABPRESS_LOCALE_FROM_PATH')) {
        $pathLocale = (string)LABPRESS_LOCALE_FROM_PATH;
        if (in_array($pathLocale, $availLocales, true)) {
            return $pathLocale;
        }
    }

    // 后台不缓存：插件文件加载时可能提前调用 __()，此时 IS_ADMIN 尚未定义，
    // 不能用那次结果污染后续的 admin_locale 过滤器。
    if (defined('IS_ADMIN') || strpos($_SERVER['SCRIPT_NAME'] ?? '', '/admin/') !== false) {
        $adminLocale = LabPress_Hooks::applyFilters('admin_locale', $defaultLocale, $availLocales);
        return is_string($adminLocale) && in_array($adminLocale, $availLocales, true) ? $adminLocale : $defaultLocale;
    }

    static $locale = null;
    if ($locale === null) {
        // 前台逻辑：URL参数 > Cookie > 系统配置
        if (!empty($_GET['lang']) && in_array($_GET['lang'], $availLocales)) {
            $locale = $_GET['lang'];
            setcookie('lang', $locale, [
                'expires'  => time() + 86400 * 30,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            return $locale;
        }
        if (!empty($_COOKIE['lang']) && in_array($_COOKIE['lang'], $availLocales)) {
            $locale = $_COOKIE['lang'];
            return $locale;
        }
        $locale = $defaultLocale;
    }
    return $locale;
}

/**
 * 翻译函数
 * @param string $key    语言键，支持点号分隔的数组路径（如 'footer.links.blog'）
 * @param string $module 模块名，对应 languages/{locale}/{module}.php
 * @return string
 */
function __($key, $module = 'common') {
    $service = \LabPress\Services::get('i18n');
    if ($service instanceof \LabPress\Contracts\I18nInterface) {
        return $service->translate((string)$key, (string)$module);
    }
    return (string)$key;
}

/**
 * 按命名路由生成 URL（v1.4.0）。
 *
 * @param array<string,mixed> $params
 */
function lp_route(string $name, array $params = [], bool $absolute = false): string
{
    return \LabPress\Routing\Router::url($name, $params, $absolute);
}

/**
 * 翻译并直接输出（等价于 echo __($key, $module)）
 */
function _e($key, $module = 'common') {
    echo __($key, $module);
}

/**
 * 获取所有可用语言包
 * @return array
 */
function getAvailableLanguages() {
    return \LabPress\I18n\Translator::available();
}

/**
 * 检查用户是否正在使用默认密码
 * @param string $username
 * @return bool
 */
function isUsingDefaultPassword($username) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $hash = $stmt->fetchColumn();
    // 默认密码常量，以后可通过配置修改
    $defaultPassword = 'lab123456';
    return $hash && password_verify($defaultPassword, $hash);
}

//=================================================
//在此处上方修改
//=================================================
// 初始化插件系统
require_once __DIR__ . '/schedule.php';
loadPlugins();

// 提前解析语言，保证 ?lang= 的 Cookie 在任何 HTML 输出之前写入
// 必须在 loadPlugins() 之后执行，让插件的 admin_locale 过滤器先注册
if (isset($_GET['lang'])) {
    getLocale();
}

LabPress_Hooks::doAction('init');
