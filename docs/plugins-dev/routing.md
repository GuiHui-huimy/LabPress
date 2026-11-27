# Routing

v1.4.0 adds a request-scoped router for plugin front pages and API endpoints. It is additive: existing root PHP pages and assets keep serving directly, and only paths that do not map to a real file reach `router.php`.

## How it is wired

- `router.php` boots LabPress, loads active plugins, then dispatches the request.
- `.htaccess` rewrites missing files/directories to `router.php`. Existing files are untouched.
- `includes/routes.php` is loaded after plugins, so plugin routes can win over future core aliases.

Site root in a subdirectory is handled by `Router::setBasePath()`, which strips the script directory before matching.

## Register a route

Do this in `plugin.php` during boot:

```php
use LabPress\Http\Reply;
use LabPress\Http\Request;
use LabPress\Routing\Router;

Router::get('/reading-list', static function (Request $request): Reply {
    $page = max(1, (int)$request->queryParam('page', 1));
    return Reply::html('<h1>Reading list</h1><p>Page ' . $page . '</p>');
}, [
    'name' => 'reading-list.index',
]);
```

The current plugin slug is recorded automatically through `Manager::current()`, so deactivation removes these routes.

API group:

```php
Router::group('/api/v1', static function (): void {
    Router::get('/reading-list', static function (Request $request): array {
        return [
            'ok' => true,
            'data' => ['items' => [], 'page' => (int)$request->queryParam('page', 1)],
        ];
    }, ['name' => 'api.reading-list']);
}, ['api' => true]);
```

Array return values become JSON automatically. A `Reply` gives explicit status, headers and body:

```php
return Reply::json(['ok' => false, 'error' => ['code' => 'E_NOT_FOUND']], 404);
return Reply::redirect('/reading-list');
```

## Patterns

| Pattern | Meaning |
|---------|---------|
| `/news/{id}` | One segment, captured as `id`. |
| `/news/{id:\d+}` | One segment constrained by a regular expression. |
| `/docs/{page?}` | Optional trailing segment. |
| `/files/{path:.*}` | Catch-all, including slashes. |

Request parameters are available in `$request->params()` and as the second handler argument. Values are URL-decoded.

Handlers may return:

- `Reply` — status, headers and body.
- `array` / `object` — JSON.
- `string` — HTML (or JSON for an API route).
- `null` — whatever the handler echoed is used.

## Named URLs

```php
Router::get('/reading-list/{slug}', $handler, ['name' => 'reading-list.show']);

echo lp_route('reading-list.show', ['slug' => 'dune']);
// /reading-list/dune

echo lp_route('reading-list.show', ['slug' => 'dune', 'ref' => 'home']);
// /reading-list/dune?ref=home
```

Unused parameters become the query string. `lp_route(..., true)` prefixes scheme and host.

## Language prefixes

When `router.php` handles a prefixed request such as `/en/reading-list/dune`, it removes the prefix before matching, sets the request locale, and passes `/reading-list/dune` to the handler. `Router::url()` and `lp_route()` automatically put the active prefix back, so generated links stay inside the current language.

```php
Router::get('/reading-list/{slug}', $handler, ['name' => 'reading-list.show']);

// Request: /en/reading-list/dune
echo lp_route('reading-list.show', ['slug' => 'dune']);
// /en/reading-list/dune
```

`$request->path()` is the unprefixed path. Use `lp_language_url()` when you need an explicit locale rather than the active one.

## Method and error behaviour

- `HEAD` automatically uses a `GET` route and drops the body.
- A path match with the wrong method returns `405` and an `Allow` header.
- No match returns `404`; API paths and `Accept: application/json` get JSON.
- Exceptions propagate to the kernel exception handler and are logged, not echoed.

## Security boundary

The router does not authenticate or authorize. A plugin API handler must call the same guards as `api/*.php` (session/auth, CSRF for state-changing requests, rate limits). A route being registered is not a permission grant.

## Manifest declarations

`plugin.json` may describe routes for review and future compatibility checks:

```json
{
  "routes": {
    "front": [{"path": "/reading-list", "handler": "ReadingController@index"}],
    "api": [{"method": "GET", "path": "/api/v1/reading-list", "handler": "ReadingApi@list"}]
  }
}
```

Declarations are metadata. The callable is registered at boot with `Router::get()`/`Router::post()`, because only the plugin knows how to load its classes.

## Test

```bash
php tests/router.php
```
