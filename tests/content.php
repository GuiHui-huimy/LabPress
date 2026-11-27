<?php
declare(strict_types=1);

chdir(dirname(__DIR__));
require __DIR__ . '/../includes/functions.php';

use LabPress\Admin\Registry;
use LabPress\Content\ContentAdmin;
use LabPress\Content\ContentApi;
use LabPress\Content\ContentRepository;
use LabPress\Content\ContentTypes;
use LabPress\Http\Request;
use LabPress\Plugin\Manifest;

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures[] = $label;
    }
};

ContentTypes::reset();
ContentTypes::removeOwner('test-content-owner');

$type = ContentTypes::register([
    'key' => 'test_content',
    'label' => 'Test content',
    'table' => 'test_content_items',
    'fields' => [
        'title' => ['type' => 'text', 'label' => 'Title', 'required' => true, 'searchable' => true, 'list' => true],
        'body' => ['type' => 'textarea', 'label' => 'Body'],
        'published' => ['type' => 'boolean', 'label' => 'Published', 'list' => true],
        'locked' => ['type' => 'text', 'label' => 'Locked', 'readonly' => true],
    ],
], ['owner' => 'test-content-owner']);

$check($type->key() === 'test_content', 'content type normalized');
$check($type->adminPage() === 'content-test_content', 'admin page default slug');
$check(Registry::has('content-test_content'), 'admin page registered');
$check(ContentTypes::get('test_content') === $type, 'content type lookup');

$db = \LabPress::db();
$db->exec('DROP TABLE IF EXISTS `test_content_items`');
$db->exec('CREATE TABLE `test_content_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(200) NOT NULL,
    `body` TEXT NULL,
    `published` TINYINT(1) NOT NULL DEFAULT 1,
    `locked` VARCHAR(50) NOT NULL DEFAULT \'\',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

$id = ContentRepository::create('test_content', ['title' => 'First', 'body' => 'Hello', 'published' => 1]);
$check($id > 0, 'create returns id');
$second = ContentRepository::create('test_content', ['title' => 'Second', 'body' => 'World', 'published' => 0]);
$check($second > 0, 'create second row');

$row = ContentRepository::find('test_content', $id);
$check(is_array($row) && $row['title'] === 'First', 'find returns row');
$check((int)$row['published'] === 1, 'boolean stored as integer');

$check(ContentRepository::update('test_content', $id, ['title' => 'First updated', 'body' => 'Changed', 'published' => 1]), 'update returns true');
$row = ContentRepository::find('test_content', $id);
$check($row['title'] === 'First updated', 'update changes value');

$list = ContentRepository::paginate('test_content', ['page' => 1, 'per_page' => 20, 'filters' => ['published' => 1]]);
$check($list['total'] === 1, 'filter limits total');
$check($list['items'][0]['title'] === 'First updated', 'filter returns published row');

$search = ContentRepository::paginate('test_content', ['search' => 'World']);
$check($search['total'] === 1 && $search['items'][0]['title'] === 'Second', 'search finds row');

$threw = false;
try {
    ContentRepository::create('test_content', ['title' => 'No required?', 'unknown' => 'x']);
} catch (InvalidArgumentException) {
    $threw = true;
}
$check($threw, 'unknown field rejected');

$threw = false;
try {
    ContentRepository::create('test_content', ['title' => 'Readonly', 'locked' => 'x']);
} catch (InvalidArgumentException) {
    $threw = true;
}
$check($threw, 'read-only field rejected');

$threw = false;
try {
    ContentRepository::create('test_content', ['body' => 'Missing title']);
} catch (InvalidArgumentException) {
    $threw = true;
}
$check($threw, 'required field enforced');

$api = ContentApi::index(Request::create('GET', '/api/v1/content/test_content', ['per_page' => 2]), ['type' => 'test_content']);
$decoded = json_decode($api->body(), true);
$check($api->status() === 200 && ($decoded['ok'] ?? false) === true, 'content api index');
$check(($decoded['meta']['total'] ?? 0) === 2, 'content api total');
$show = ContentApi::show(Request::create('GET', '/api/v1/content/test_content/1'), ['type' => 'test_content', 'id' => (string)$id]);
$check($show->status() === 200, 'content api show');
$missing = ContentApi::show(Request::create('GET', '/api/v1/content/test_content/999999'), ['type' => 'test_content', 'id' => '999999']);
$check($missing->status() === 404, 'content api missing 404');
$unknown = ContentApi::index(Request::create('GET', '/api/v1/content/nope'), ['type' => 'nope']);
$check($unknown->status() === 404, 'unknown content type 404');

ob_start();
$_SESSION['permissions'] = ['all'];
ContentAdmin::render($type);
$adminHtml = (string)ob_get_clean();
$check(str_contains($adminHtml, 'Test content'), 'admin page renders type title');
$check(str_contains($adminHtml, 'First updated'), 'admin page lists row');

$check(ContentRepository::delete('test_content', $second), 'delete returns true');
$check(ContentRepository::find('test_content', $second) === null, 'delete removes row');
$check(ContentRepository::paginate('test_content')['total'] === 1, 'delete updates total');

$manifest = Manifest::fromDirectory(__DIR__ . '/../examples/example-notes');
$check($manifest['ok'], 'example manifest valid');
$check(count($manifest['manifest']['content_types'] ?? []) === 1, 'example manifest declares a content type');
$check(($manifest['manifest']['content_types'][0]['key'] ?? '') === 'notes', 'example manifest content type key');

ContentTypes::removeOwner('test-content-owner');
$check(ContentTypes::get('test_content') === null, 'removeOwner removes content type');
$check(!Registry::has('content-test_content'), 'removeOwner removes admin page');

$db->exec('DROP TABLE IF EXISTS `test_content_items`');

if ($failures !== []) {
    fwrite(STDERR, 'CONTENT FAIL (' . count($failures) . '/' . $checks . ')' . PHP_EOL);
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . PHP_EOL);
    }
    exit(1);
}
echo 'CONTENT OK ' . $checks . PHP_EOL;
