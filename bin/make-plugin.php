<?php
declare(strict_types=1);

/**
 * Create a plugin scaffold.
 *
 * Usage:
 *   php bin/make-plugin.php reading-list --name="Reading List" --author="LabPress"
 *   php bin/make-plugin.php reading-list --content-type
 *
 * Options:
 *   --name=          human name (default: slug)
 *   --author=        author (default: LabPress Community)
 *   --description=   manifest description
 *   --version=       initial version (default: 0.1.0)
 *   --output=        target directory (default: plugins/{slug})
 *   --content-type   also declare a ContentTypes example
 *   --force          overwrite an existing target
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

$root = dirname(__DIR__);
$args = array_slice($argv, 1);
$options = [
    'name' => '',
    'author' => 'LabPress Community',
    'description' => '',
    'version' => '0.1.0',
    'output' => '',
    'content_type' => false,
    'force' => false,
];
$slug = '';

foreach ($args as $arg) {
    if ($arg === '--force') {
        $options['force'] = true;
        continue;
    }
    if ($arg === '--content-type') {
        $options['content_type'] = true;
        continue;
    }
    if (preg_match('/^--(name|author|description|version|output)=(.*)$/s', $arg, $m)) {
        $options[$m[1]] = $m[2];
        continue;
    }
    if (str_starts_with($arg, '--')) {
        fwrite(STDERR, "Unknown option: {$arg}\n");
        exit(2);
    }
    if ($slug !== '') {
        fwrite(STDERR, "Only one slug is accepted.\n");
        exit(2);
    }
    $slug = strtolower(trim($arg));
}

if (!preg_match('/^[a-z][a-z0-9-]{1,63}$/', $slug)) {
    fwrite(STDERR, "Usage: php bin/make-plugin.php <slug> [--name=...] [--author=...] [--version=...] [--output=...] [--content-type] [--force]\n");
    fwrite(STDERR, "Slug must be lowercase letters, numbers and hyphens, 2-64 characters.\n");
    exit(2);
}

$name = trim((string)$options['name']) !== '' ? trim((string)$options['name']) : ucwords(str_replace('-', ' ', $slug));
$description = trim((string)$options['description']) !== '' ? trim((string)$options['description']) : 'A LabPress plugin scaffold.';
$version = trim((string)$options['version']);
$target = trim((string)$options['output']) !== '' ? trim((string)$options['output']) : $root . '/plugins/' . $slug;
if (!str_starts_with($target, '/')) {
    $target = $root . '/' . $target;
}
$target = rtrim($target, '/');

if (is_dir($target) && !$options['force']) {
    fwrite(STDERR, "Target already exists: {$target} (use --force to overwrite)\n");
    exit(1);
}

$dirs = [
    $target,
    $target . '/languages/zh_CN',
    $target . '/languages/en_US',
];
foreach ($dirs as $dir) {
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        fwrite(STDERR, "Cannot create directory: {$dir}\n");
        exit(1);
    }
}

$manifest = [
    'slug' => $slug,
    'name' => $name,
    'version' => $version,
    'description' => $description,
    'author' => (string)$options['author'],
    'license' => 'GPL-3.0-or-later',
    'requires' => ['core' => '>=1.4.0-dev', 'php' => '>=8.1'],
    'provides' => [$slug],
    'conflicts' => [],
    'settings' => [
        [
            'key' => 'greeting',
            'type' => 'text',
            'label' => 'Greeting',
            'default' => 'Hello from ' . $name,
            'required' => true,
            'maxlength' => 200,
        ],
    ],
];

$contentTypeBlock = '';
$contentTypeManifest = '';
if ($options['content_type']) {
    $table = str_replace('-', '_', $slug) . '_items';
    $contentTypeBlock = <<<'PHP'

/**
 * Declare a content type and create its table on activation.
 */
\LabPress\Content\ContentTypes::register([
    'key' => '__SLUG___items',
    'label' => '__NAME__ items',
    'table' => '__TABLE__',
    'fields' => [
        'title' => ['type' => 'text', 'label' => 'Title', 'required' => true, 'searchable' => true, 'list' => true],
        'body' => ['type' => 'textarea', 'label' => 'Body'],
        'published' => ['type' => 'boolean', 'label' => 'Published', 'list' => true],
    ],
    'admin' => ['title' => '__NAME__ items', 'permission' => 'all', 'page' => 'content-__SLUG___items'],
    'api' => ['public' => true],
    'i18n' => ['entity' => '__SLUG___items'],
]);

Hooks::addAction('plugin_activation', static function ($activated): void {
    if (strtolower((string)$activated) !== '__SLUG__') {
        return;
    }
    $db = \LabPress::db();
    $db->exec('CREATE TABLE IF NOT EXISTS `__TABLE__` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `title` VARCHAR(200) NOT NULL,
        `body` TEXT NULL,
        `published` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
});
PHP;
    $contentTypeBlock = str_replace(
        ['__SLUG___items', '__SLUG__', '__NAME__', '__TABLE__'],
        [$slug . '_items', $slug, $name, $table],
        $contentTypeBlock
    );
    $contentTypeManifest = json_encode([[
        'key' => $slug . '_items',
        'table' => $table,
        'label' => $name . ' items',
        'fields' => [
            'title' => ['type' => 'text', 'label' => 'Title', 'required' => true, 'searchable' => true, 'list' => true],
            'body' => ['type' => 'textarea', 'label' => 'Body'],
            'published' => ['type' => 'boolean', 'label' => 'Published', 'list' => true],
        ],
        'admin' => ['title' => $name . ' items', 'page' => 'content-' . $slug . '_items', 'permission' => 'all'],
        'api' => ['public' => true],
        'i18n' => ['entity' => $slug . '_items'],
    ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $manifest['content_types'] = json_decode($contentTypeManifest, true);
}

file_put_contents(
    $target . '/plugin.json',
    json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n"
);

$php = <<<'PHP'
<?php
/**
 * Plugin Name: __NAME__
 * Description: __DESCRIPTION__
 * Version: __VERSION__
 * Author: __AUTHOR__
 * Requires LabPress: >=1.4.0-dev
 */

use LabPress\Admin\Registry;
use LabPress\Hooks;
use LabPress\Http\Reply;
use LabPress\Http\Request;
use LabPress\Plugin\Settings;
use LabPress\Routing\Router;

/**
 * A small front page proving the route layer works.
 */
Router::get('/__SLUG__', static function (Request $request): Reply {
    $greeting = (string)Settings::get('__SLUG__', 'greeting', 'Hello from __NAME__');
    return Reply::html('<!doctype html><html><head><meta charset="utf-8"><title>'
        . e('__NAME__') . '</title></head><body><main style="max-width:760px;margin:80px auto;font-family:system-ui,sans-serif;">'
        . '<h1>' . e($greeting) . '</h1><p>This page is served by the __SLUG__ plugin.</p>'
        . '<p><a href="/__SLUG__/api">JSON API</a></p></main></body></html>');
}, ['name' => '__SLUG__.front']);

/**
 * A small JSON endpoint.
 */
Router::get('/__SLUG__/api', static function (Request $request): Reply {
    return Reply::json([
        'ok' => true,
        'plugin' => '__SLUG__',
        'greeting' => (string)Settings::get('__SLUG__', 'greeting', 'Hello from __NAME__'),
    ]);
}, ['name' => '__SLUG__.api', 'api' => true]);

/**
 * The plugin settings page is registered through Admin\Registry; the core
 * handles login, permission, CSRF and exception rendering.
 */
$pluginSlug = '__SLUG__';
$module = 'plugin:' . $pluginSlug;
$titleKey = '__SLUG___title';
$introKey = '__SLUG___intro';
$greetingKey = '__SLUG___greeting';
Registry::register('__SLUG__-settings', __($titleKey, $module), static function () use ($module, $titleKey, $introKey, $greetingKey, $pluginSlug): void {
    $settings = Settings::all($pluginSlug);
    echo '<div class="card"><div class="card-header"><h3>' . e(__($titleKey, $module)) . '</h3></div>';
    echo '<div class="card-body"><p>' . e(__($introKey, $module)) . '</p>';
    echo '<p><strong>' . e(__($greetingKey, $module)) . ':</strong> ' . e((string)($settings['greeting'] ?? '')) . '</p>';
    echo '</div></div>';
}, 'all', 'all');
PHP;
$php .= "\n" . $contentTypeBlock . "\n";

file_put_contents($target . '/plugin.php', str_replace(
    ['__NAME__', '__DESCRIPTION__', '__VERSION__', '__AUTHOR__', '__SLUG__'],
    [$name, $description, $version, (string)$options['author'], $slug],
    $php
));

$zh = [
    'zh_CN' => [
        $slug . '_title' => $name . ' 设置',
        $slug . '_intro' => '这个页面由插件通过 Admin Registry 注册。',
        $slug . '_greeting' => '问候语',
    ],
    'en_US' => [
        $slug . '_title' => $name . ' Settings',
        $slug . '_intro' => 'This page is registered by the plugin through Admin Registry.',
        $slug . '_greeting' => 'Greeting',
    ],
];
foreach ($zh as $locale => $strings) {
    file_put_contents(
        $target . '/languages/' . $locale . '/plugin.php',
        "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export($strings, true) . ";\n"
    );
}

$readme = "# {$name}\n\n{$description}\n\n"
    . "- Front: `/__SLUG__` (replace with your route)\n"
    . "- API: `/__SLUG__/api`\n"
    . "- Admin: `?view=__SLUG__-settings`\n\n"
    . "## Structure\n\n"
    . "- `plugin.json` — Manifest v2 (slug, settings, optional content type)\n"
    . "- `plugin.php` — routes, admin page, optional ContentTypes declaration\n"
    . "- `languages/{locale}/plugin.php` — `plugin:__SLUG__` catalog\n\n"
    . "## Next steps\n\n"
    . "1. Rename the plugin folder to `__SLUG__` if needed and run `php tools/lint-plugin.php plugins/__SLUG__ --strict-version-sync --strict-php-header`.\n"
    . "2. Activate it from the admin panel.\n"
    . "3. Add your real routes, content types, hooks and translations.\n";
file_put_contents($target . '/README.md', str_replace(['__SLUG__', '__NAME__'], [$slug, $name], $readme));

echo "Created {$target}\n";
echo "  plugin.json\n  plugin.php\n  languages/zh_CN/plugin.php\n  languages/en_US/plugin.php\n  README.md\n";
echo "Next: php tools/lint-plugin.php {$target} --strict-version-sync --strict-php-header\n";
