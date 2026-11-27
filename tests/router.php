<?php
declare(strict_types=1);

chdir(dirname(__DIR__));
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/routes.php';

use LabPress\Http\Reply;
use LabPress\Http\Request;
use LabPress\Plugin\Manifest;
use LabPress\Routing\Router;

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures[] = $label;
    }
};

Router::reset();

Router::get('/hello/{name}', static function (Request $request, array $params): Reply {
    return Reply::text('Hello ' . $params['name'] . ' (' . $request->path() . ')');
}, ['name' => 'hello']);

$reply = Router::handle(Request::create('GET', '/hello/World'));
$check($reply->status() === 200, 'static route matches');
$check($reply->body() === 'Hello World (/hello/World)', 'route params are passed');

$check(Router::url('hello', ['name' => 'Jane Doe', 'ref' => 'mail']) === '/hello/Jane%20Doe?ref=mail', 'named route URL generation');
$check(Router::url('hello', ['name' => 'Jane Doe', 'ref' => 'mail'], true) !== '', 'absolute route URL generation');

Router::setLanguagePrefix('/en');
$prefixed = Router::handle(Request::create('GET', '/en/hello/World'));
$check($prefixed->status() === 200 && $prefixed->body() === 'Hello World (/hello/World)', 'language prefix matches route and strips handler path');
$check(Router::url('hello', ['name' => 'Jane Doe']) === '/en/hello/Jane%20Doe', 'named route URL carries language prefix');
Router::setLanguagePrefix('');
Router::setBasePath('/sub');
Router::setLanguagePrefix('/en');
$check(Router::url('hello', ['name' => 'Jane Doe']) === '/sub/en/hello/Jane%20Doe', 'named route URL combines base path and language prefix');
Router::setLanguagePrefix('');
Router::setBasePath('');

Router::get('/docs/{page?}', static fn(Request $r, array $p): Reply => Reply::html('Page:' . ($p['page'] ?? 'home')), ['name' => 'docs']);
$check(Router::handle(Request::create('GET', '/docs'))->body() === 'Page:home', 'optional route segment omitted');
$check(Router::handle(Request::create('GET', '/docs/intro'))->body() === 'Page:intro', 'optional route segment present');

Router::get('/item/{id:\d+}', static fn(Request $r, array $p): Reply => Reply::text('Item ' . $p['id']), ['name' => 'item']);
$check(Router::handle(Request::create('GET', '/item/42'))->body() === 'Item 42', 'numeric route constraint matches');
$check(Router::handle(Request::create('GET', '/item/abc'))->status() === 404, 'numeric route constraint rejects text');

Router::post('/submit', static fn(): Reply => Reply::text('posted'));
$methodReply = Router::handle(Request::create('GET', '/submit'));
$check($methodReply->status() === 405, 'method mismatch returns 405');
$check($methodReply->header('Allow') === 'POST', '405 carries Allow header');

Router::group('/api/v1', static function (): void {
    Router::get('/ping', static fn(): array => ['ok' => true, 'data' => ['pong' => true]], ['api' => true]);
});
$apiReply = Router::handle(Request::create('GET', '/api/v1/ping'));
$check($apiReply->status() === 200, 'API route matches');
$check($apiReply->header('Content-Type') === 'application/json; charset=utf-8', 'API route returns JSON');
$check($apiReply->body() === '{"ok":true,"data":{"pong":true}}', 'API route body is JSON');

$api404 = Router::handle(Request::create('GET', '/api/v1/missing'));
$check($api404->status() === 404, 'API route missing returns 404');
$check($api404->header('Content-Type') === 'application/json; charset=utf-8', 'API 404 is JSON');

Router::get('/head-test', static fn(): Reply => new Reply('body', 200, ['Content-Type' => 'text/plain']));
$headReply = Router::handle(Request::create('HEAD', '/head-test'));
$check($headReply->status() === 200, 'HEAD uses GET route');
$check($headReply->body() === '', 'HEAD suppresses body');

Router::get('/owner-test', static fn(): Reply => Reply::text('owned'), ['plugin' => 'demo-plugin']);
$check(count(Router::routes()) > 0, 'routes are listed');
Router::removeOwner('demo-plugin');
$check(Router::handle(Request::create('GET', '/owner-test'))->status() === 404, 'owner removal removes route');

Router::get('/echo', static function (Request $request): string {
    return $request->queryParam('q', '') . '|' . $request->input('x', '');
});
$echo = Router::handle(Request::create('GET', '/echo', ['q' => 'hello'], ['x' => 'body']));
$check($echo->body() === 'hello|body', 'request query and body access');

Router::get('/buffer', static function (): void {
    echo 'buffered';
});
$check(Router::handle(Request::create('GET', '/buffer'))->body() === 'buffered', 'echoed handler output is captured');

$manifest = Manifest::fromDirectory(dirname(__DIR__) . '/plugins/footer-info', false);
$check($manifest['ok'], 'manifest remains valid with routes field');
$check(is_array($manifest['manifest']['routes']['front'] ?? null), 'manifest exposes routes.front');
$check(is_array($manifest['manifest']['routes']['api'] ?? null), 'manifest exposes routes.api');

if ($failures !== []) {
    fwrite(STDERR, "ROUTER FAILED\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . "\n");
    }
    exit(1);
}
echo 'ROUTER OK (' . $checks . " checks)\n";
