<?php
/**
 * Plugin Name: Example Notes
 * Description: v1.4.0 内容类型参考插件：自定义表、后台 CRUD、前台路由、JSON API、设置与 i18n。
 * Version: 1.0.0
 * Author: LabPress Community
 * Requires LabPress: >=1.4.0-dev
 */

use LabPress\Content\ContentRepository;
use LabPress\Content\ContentTypes;
use LabPress\Http\Reply;
use LabPress\Http\Request;
use LabPress\Plugin\Settings;
use LabPress\Routing\Router;

/**
 * Declare the content type. This is intentionally done at boot, before routes
 * are dispatched, so the admin page and i18n entity are available everywhere.
 */
ContentTypes::register([
    'key' => 'notes',
    'label' => '示例笔记',
    'table' => 'example_notes',
    'id_field' => 'id',
    'fields' => [
        'title' => ['type' => 'text', 'label' => '标题', 'required' => true, 'translatable' => true, 'maxlength' => 200, 'searchable' => true, 'list' => true],
        'summary' => ['type' => 'text', 'label' => '摘要', 'translatable' => true, 'maxlength' => 500, 'searchable' => true, 'list' => true],
        'body' => ['type' => 'textarea', 'label' => '正文', 'translatable' => true, 'searchable' => true],
        'published' => ['type' => 'boolean', 'label' => '已发布', 'list' => true],
    ],
    'admin' => ['title' => '示例笔记', 'permission' => 'all', 'page' => 'content-notes'],
    'api' => ['public' => true],
    'i18n' => ['entity' => 'notes'],
    'list' => ['per_page' => 6],
]);

/**
 * Create the demo table and seed rows. Runs after the plugin is activated.
 */
function example_notes_install(): void
{
    $db = \LabPress::db();
    $db->exec('CREATE TABLE IF NOT EXISTS `example_notes` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `title` VARCHAR(200) NOT NULL,
        `summary` VARCHAR(500) NOT NULL DEFAULT \'\',
        `body` MEDIUMTEXT NULL,
        `published` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    $count = (int)$db->query('SELECT COUNT(*) FROM `example_notes`')->fetchColumn();
    if ($count > 0) {
        return;
    }
    $rows = [
        ['为什么要做内容类型', '插件不应该复制一套后台 CRUD；声明表结构和字段，内核负责通用读写。', "内容类型只描述字段，不接管建表。\n\n插件在激活时创建自己的表，再通过 ContentTypes 注册；后台列表、编辑页与 API 由内核生成。", 1],
        ['路由是增量层', '旧页面继续保持 /news.php 这样的地址，新插件从 /notes 这类干净路径开始。', "Router 只接管不存在的文件与目录，因此不会打碎旧链接。\n\n插件停用或卸载时会按 owner 自动撤销路由。", 1],
        ['可翻译字段', 'title、summary、body 声明为 translatable 后，内核按当前 locale 自动覆盖。', "翻译仍存放在 i18n 表，不复制一份内容表。\n\n没有翻译时回落到源语言。", 1],
        ['一份草稿', '未发布的内容不会出现在前台列表和详情。', "这条记录用于验证 published 过滤。", 0],
    ];
    $stmt = $db->prepare('INSERT INTO `example_notes` (`title`, `summary`, `body`, `published`) VALUES (?, ?, ?, ?)');
    foreach ($rows as $row) {
        $stmt->execute($row);
    }
}

\LabPress_Hooks::addAction('plugin_activation', static function ($slug): void {
    if (strtolower((string)$slug) === 'example-notes') {
        example_notes_install();
    }
});

/**
 * Render a page shell around the site header/footer.
 */
function example_notes_page(string $title, string $main): Reply
{
    $base = Router::basePath();
    $baseHref = ($base === '' ? '/' : $base . '/');
    ob_start();
    include LABPRESS_ROOT . '/includes/header.php';
    $header = (string)ob_get_clean();
    ob_start();
    include LABPRESS_ROOT . '/includes/footer.php';
    $footer = (string)ob_get_clean();

    ob_start();
    \LabPress_Hooks::doAction('before_head_end');
    $headEnd = (string)ob_get_clean();

    $html = '<!DOCTYPE html><html ' . lp_html_lang_attr() . '><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<base href="' . e($baseHref) . '">'
        . '<title>' . e($title) . ' - ' . e((string)\LabPress::config('site_name', 'LabPress')) . '</title>'
        . '<link rel="stylesheet" href="assets/fontawesome/css/all.min.css">'
        . '<link rel="stylesheet" href="assets/css/header.css">'
        . '<style>
            .notes-wrap{max-width:900px;margin:0 auto;padding:120px 20px 60px;}
            .notes-title{font-size:2rem;margin:0 0 8px;}
            .notes-lead{color:#666;margin:0 0 32px;}
            .notes-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:18px;}
            .note-card{border:1px solid #e6e1d8;border-radius:14px;padding:20px;background:#fff;transition:transform .2s,box-shadow .2s;}
            .note-card:hover{transform:translateY(-2px);box-shadow:0 10px 30px rgba(0,0,0,.08);}
            .note-card h2{font-size:1.15rem;margin:0 0 10px;}
            .note-card p{color:#666;line-height:1.7;margin:0 0 14px;}
            .note-meta{font-size:.8rem;color:#999;}
            .note-body{line-height:1.9;color:#333;}
            .notes-pager{display:flex;gap:8px;margin-top:28px;}
            .notes-pager a,.notes-pager span{padding:6px 12px;border:1px solid #ddd;border-radius:8px;text-decoration:none;color:#333;}
            .notes-pager .active{background:#165DFF;border-color:#165DFF;color:#fff;}
            .note-back{display:inline-block;margin-bottom:20px;color:#165DFF;text-decoration:none;}
        </style>'
        . $headEnd
        . '</head><body>' . $header . $main . $footer . '</body></html>';
    return Reply::html($html);
}

Router::get('/notes', static function (Request $request): Reply {
    $page = max(1, (int)$request->queryParam('page', 1));
    $perPage = max(1, min(30, (int)Settings::get('example-notes', 'per_page', 6)));
    $list = ContentRepository::paginate('notes', [
        'page' => $page,
        'per_page' => $perPage,
        'filters' => ['published' => 1],
    ]);

    $cards = '';
    foreach ($list['items'] as $item) {
        $url = Router::url('notes.show', ['id' => (int)$item['id']]);
        $cards .= '<article class="note-card"><h2><a href="' . e($url) . '" style="color:inherit;text-decoration:none;">'
            . e((string)$item['title']) . '</a></h2><p>' . e((string)$item['summary']) . '</p>'
            . '<div class="note-meta">示例内容</div></article>';
    }
    if ($cards === '') {
        $cards = '<p class="notes-lead">还没有已发布的笔记。</p>';
    }

    $pager = '';
    if ($list['pages'] > 1) {
        $pager = '<nav class="notes-pager">';
        for ($i = 1; $i <= $list['pages']; $i++) {
            $url = Router::url('notes.index', ['page' => $i]);
            $pager .= $i === $list['page']
                ? '<span class="active">' . $i . '</span>'
                : '<a href="' . e($url) . '">' . $i . '</a>';
        }
        $pager .= '</nav>';
    }

    $main = '<main class="notes-wrap"><h1 class="notes-title">示例笔记</h1>'
        . '<p class="notes-lead">由 example-notes 插件通过 ContentTypes 注册，列表、详情和 /api/v1/notes 共用同一份数据。</p>'
        . '<div class="notes-grid">' . $cards . '</div>' . $pager . '</main>';
    return example_notes_page('示例笔记', $main);
}, ['name' => 'notes.index']);

Router::get('/notes/{id}', static function (Request $request, array $params): Reply {
    $item = ContentRepository::find('notes', (int)($params['id'] ?? 0));
    if ($item === null || empty($item['published'])) {
        return Reply::html('<!doctype html><meta charset="utf-8"><title>404</title><h1>404</h1><p>笔记不存在。</p>', 404);
    }
    $body = nl2br(e((string)$item['body']));
    $main = '<main class="notes-wrap"><a class="note-back" href="' . e(Router::url('notes.index')) . '">← 返回列表</a>'
        . '<h1 class="notes-title">' . e((string)$item['title']) . '</h1>'
        . '<p class="notes-lead">' . e((string)$item['summary']) . '</p>'
        . '<div class="note-body">' . $body . '</div></main>';
    return example_notes_page((string)$item['title'], $main);
}, ['name' => 'notes.show']);

Router::get('/api/v1/notes', static function (Request $request): Reply {
    $page = max(1, (int)$request->queryParam('page', 1));
    $perPage = max(1, min(100, (int)$request->queryParam('per_page', 20)));
    $list = ContentRepository::paginate('notes', [
        'page' => $page,
        'per_page' => $perPage,
        'filters' => ['published' => 1],
    ]);
    return Reply::json([
        'ok' => true,
        'data' => $list['items'],
        'meta' => ['total' => $list['total'], 'page' => $list['page'], 'per_page' => $list['per_page'], 'pages' => $list['pages']],
    ]);
}, ['name' => 'notes.api', 'api' => true]);

\LabPress_Hooks::addAction('plugin_uninstalled', static function ($slug): void {
    if (strtolower((string)$slug) === 'example-notes' && class_exists(\LabPress\Support\Logger::class)) {
        \LabPress\Support\Logger::info('example-notes uninstalled; demo table retained', ['plugin' => 'example-notes']);
    }
});
