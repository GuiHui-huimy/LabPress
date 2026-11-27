<?php
declare(strict_types=1);

namespace LabPress\Routing;

use LabPress\Http\Reply;
use LabPress\Http\Request;
use RuntimeException;
use Throwable;

/**
 * Request-scoped route registry and dispatcher.
 *
 * Routes are registered during plugin boot (or from core bootstrap) and
 * dispatched by `router.php` for paths that do not map to a real file.
 */
final class Router
{
    /** @var array<int,Route> */
    private static array $routes = [];
    /** @var array<int,string> */
    private static array $prefixes = [];
    /** @var array<int,array<string,mixed>> */
    private static array $options = [];
    private static int $counter = 0;
    private static string $basePath = '';
    private static string $languagePrefix = '';
    private static ?Route $current = null;

    /**
     * @param array<int,string>|string $methods
     * @param array{name?:string,plugin?:string,priority?:int,api?:bool} $options
     */
    public static function add(array|string $methods, string $path, mixed $handler, array $options = []): Route
    {
        $prefix = implode('', self::$prefixes);
        $path = $prefix . '/' . ltrim($path, '/');
        if ($prefix === '' && $path !== '/') {
            $path = '/' . ltrim($path, '/');
        }
        $options = array_merge(
            self::$options === [] ? [] : self::$options[count(self::$options) - 1],
            $options
        );
        if (empty($options['plugin']) && class_exists(\LabPress\Plugin\Manager::class)) {
            $current = \LabPress\Plugin\Manager::current();
            if ($current !== null) {
                $options['plugin'] = $current;
            }
        }
        $options['priority'] = (int)($options['priority'] ?? 100);
        $options['id'] = ++self::$counter;
        $route = new Route($path, is_array($methods) ? $methods : [$methods], $handler, $options);
        self::$routes[] = $route;
        usort(self::$routes, static function (Route $a, Route $b): int {
            $pa = $a->priority();
            $pb = $b->priority();
            return $pa === $pb ? 0 : ($pa <=> $pb);
        });
        return $route;
    }

    public static function get(string $path, mixed $handler, array $options = []): Route
    {
        return self::add('GET', $path, $handler, $options);
    }

    public static function post(string $path, mixed $handler, array $options = []): Route
    {
        return self::add('POST', $path, $handler, $options);
    }

    public static function put(string $path, mixed $handler, array $options = []): Route
    {
        return self::add('PUT', $path, $handler, $options);
    }

    public static function patch(string $path, mixed $handler, array $options = []): Route
    {
        return self::add('PATCH', $path, $handler, $options);
    }

    public static function delete(string $path, mixed $handler, array $options = []): Route
    {
        return self::add('DELETE', $path, $handler, $options);
    }

    public static function any(string $path, mixed $handler, array $options = []): Route
    {
        return self::add('ANY', $path, $handler, $options);
    }

    /**
     * Register routes under a shared prefix, e.g. `/api/v1`.
     *
     * @param array{name?:string,plugin?:string,priority?:int,api?:bool} $options
     */
    public static function group(string $prefix, callable $routes, array $options = []): void
    {
        self::$prefixes[] = '/' . trim($prefix, '/');
        self::$options[] = $options;
        try {
            $routes();
        } finally {
            array_pop(self::$prefixes);
            array_pop(self::$options);
        }
    }

    public static function handle(Request $request): Reply
    {
        self::$current = null;
        $allowed = [];
        $path = $request->path();
        if (self::$languagePrefix !== '') {
            if ($path === self::$languagePrefix) {
                $path = '/';
            } elseif (str_starts_with($path, self::$languagePrefix . '/')) {
                $path = substr($path, strlen(self::$languagePrefix)) ?: '/';
            }
        }
        foreach (self::$routes as $route) {
            $params = $route->match($path);
            if ($params === null) {
                continue;
            }
            if (!$route->allows($request->method())) {
                foreach ($route->methods() as $method) {
                    if ($method !== 'ANY') {
                        $allowed[$method] = true;
                    }
                }
                continue;
            }
            self::$current = $route;
            $reply = self::invoke($route, $request->withPath($path)->withParams($params), $params);
            if ($request->method() === 'HEAD') {
                $reply = $reply->withBody('');
            }
            return $reply;
        }
        if ($allowed !== []) {
            return Reply::json([
                'ok' => false,
                'error' => ['code' => 'E_METHOD', 'message' => 'Method not allowed'],
            ], 405, ['Allow' => implode(', ', array_keys($allowed))]);
        }
        return self::notFound($request);
    }

    public static function dispatch(?Request $request = null): bool
    {
        $request ??= Request::fromGlobals();
        $reply = self::handle($request);
        $reply->send();
        return $reply->status() < 400;
    }

    /**
     * @param array<string,mixed> $params
     */
    private static function invoke(Route $route, Request $request, array $params): Reply
    {
        $handler = self::resolveHandler($route->handler());
        ob_start();
        try {
            $result = $handler($request, $params);
            $buffer = (string)ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        if ($result instanceof Reply) {
            return $result;
        }
        if (is_array($result) || is_object($result)) {
            return Reply::json($result);
        }
        if (is_string($result)) {
            $buffer .= $result;
        }
        if ($route->isApi() && $buffer === '') {
            return Reply::json(['ok' => true, 'data' => null]);
        }
        return new Reply($buffer, 200, $route->isApi()
            ? ['Content-Type' => 'application/json; charset=utf-8']
            : ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /**
     * @param mixed $handler
     */
    private static function resolveHandler(mixed $handler): callable
    {
        if (is_string($handler) && str_contains($handler, '@')) {
            [$class, $method] = explode('@', $handler, 2);
            if (!class_exists($class)) {
                throw new RuntimeException('Route controller not found: ' . $class);
            }
            $instance = new $class();
            if (!is_callable([$instance, $method])) {
                throw new RuntimeException('Route action not callable: ' . $class . '@' . $method);
            }
            return [$instance, $method];
        }
        if (is_array($handler) && count($handler) === 2) {
            $class = $handler[0];
            if (is_string($class) && class_exists($class)) {
                $class = new $class();
            }
            if (is_callable([$class, $handler[1]])) {
                return [$class, $handler[1]];
            }
        }
        if (!is_callable($handler)) {
            throw new RuntimeException('Route handler is not callable.');
        }
        return $handler;
    }

    /**
     * @param array<string,mixed> $params
     */
    public static function url(string $name, array $params = [], bool $absolute = false): string
    {
        $route = self::named($name);
        if ($route === null) {
            throw new RuntimeException('Unknown route: ' . $name);
        }
        $path = $route->url($params, self::$basePath);
        if (self::$languagePrefix !== '') {
            $base = rtrim(self::$basePath, '/');
            if ($base !== '' && str_starts_with($path, $base)) {
                $path = $base . self::$languagePrefix . substr($path, strlen($base));
            } else {
                $path = self::$languagePrefix . ($path === '/' ? '/' : $path);
            }
        }
        if (!$absolute) {
            return $path;
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        return $scheme . '://' . $host . $path;
    }

    public static function named(string $name): ?Route
    {
        foreach (self::$routes as $route) {
            if ($route->name() === $name) {
                return $route;
            }
        }
        return null;
    }

    public static function current(): ?Route
    {
        return self::$current;
    }

    /**
     * @return array<int,Route>
     */
    public static function routes(): array
    {
        return self::$routes;
    }

    public static function removeOwner(string $owner): void
    {
        if ($owner === '') {
            return;
        }
        self::$routes = array_values(array_filter(
            self::$routes,
            static fn(Route $route): bool => $route->owner() !== $owner
        ));
    }

    public static function setBasePath(string $basePath): void
    {
        $basePath = '/' . trim($basePath, '/');
        self::$basePath = $basePath === '/' ? '' : $basePath;
    }

    public static function basePath(): string
    {
        return self::$basePath;
    }

    public static function setLanguagePrefix(string $prefix): void
    {
        $prefix = trim($prefix);
        if ($prefix === '') {
            self::$languagePrefix = '';
            return;
        }
        self::$languagePrefix = '/' . trim($prefix, '/');
    }

    public static function languagePrefix(): string
    {
        return self::$languagePrefix;
    }

    public static function reset(): void
    {
        self::$routes = [];
        self::$prefixes = [];
        self::$options = [];
        self::$counter = 0;
        self::$basePath = '';
        self::$languagePrefix = '';
        self::$current = null;
    }

    private static function notFound(Request $request): Reply
    {
        if ($request->wantsJson()) {
            return Reply::json([
                'ok' => false,
                'error' => ['code' => 'E_NOT_FOUND', 'message' => 'Not Found'],
            ], 404);
        }
        return Reply::html(
            '<!doctype html><html><head><meta charset="utf-8"><title>404 Not Found</title></head>'
            . '<body><h1>404 Not Found</h1><p>The requested path does not match any route.</p></body></html>',
            404
        );
    }
}
