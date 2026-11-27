<?php
declare(strict_types=1);

namespace LabPress\Routing;

use RuntimeException;

/**
 * One compiled route. Patterns support `{name}`, `{name?}`, `{name:regex}`.
 */
final class Route
{
    private string $regex;
    /** @var array<int,string> */
    private array $paramNames = [];
    /** @var array<int,string> */
    private array $methods;

    /**
     * @param array<int,string> $methods
     * @param array{name?:string,plugin?:string,priority?:int,api?:bool} $options
     */
    public function __construct(
        private string $path,
        array $methods,
        private mixed $handler,
        private array $options = []
    ) {
        $this->path = self::normalizePath($path);
        $methods = array_map(static fn(string $method): string => strtoupper(trim($method)), $methods);
        $this->methods = array_values(array_filter($methods, static fn(string $method): bool => $method !== ''));
        if ($this->methods === []) {
            $this->methods = ['GET'];
        }
        [$this->regex, $this->paramNames] = self::compile($this->path);
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @return array<int,string>
     */
    public function methods(): array
    {
        return $this->methods;
    }

    public function allows(string $method): bool
    {
        $method = strtoupper($method);
        if ($method === 'HEAD' && in_array('GET', $this->methods, true)) {
            return true;
        }
        return in_array('ANY', $this->methods, true) || in_array($method, $this->methods, true);
    }

    public function handler(): mixed
    {
        return $this->handler;
    }

    public function name(): string
    {
        return (string)($this->options['name'] ?? '');
    }

    public function owner(): string
    {
        return (string)($this->options['plugin'] ?? '');
    }

    public function priority(): int
    {
        return (int)($this->options['priority'] ?? 100);
    }

    public function isApi(): bool
    {
        return (bool)($this->options['api'] ?? false) || str_starts_with($this->path, '/api');
    }

    /**
     * @return array<string,mixed>|null Matched parameters, or null when no match.
     */
    public function match(string $path): ?array
    {
        $path = self::normalizePath($path);
        if (!preg_match($this->regex, $path, $matches)) {
            return null;
        }
        $params = [];
        foreach ($this->paramNames as $name) {
            if (isset($matches[$name]) && $matches[$name] !== '') {
                $params[$name] = rawurldecode((string)$matches[$name]);
            }
        }
        return $params;
    }

    /**
     * Build a URL for this route. Unused parameters become a query string.
     *
     * @param array<string,mixed> $params
     */
    public function url(array $params = [], string $base = ''): string
    {
        $segments = [];
        foreach (self::segments($this->path) as $segment) {
            if ($segment === '') {
                continue;
            }
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([^}]+))?(\?)?\}$/', $segment, $m) !== 1) {
                $segments[] = $segment;
                continue;
            }
            $name = $m[1];
            $optional = ($m[3] ?? '') === '?';
            if (!array_key_exists($name, $params)) {
                if ($optional) {
                    continue;
                }
                throw new RuntimeException('Missing route parameter: ' . $name);
            }
            $segments[] = str_replace('%2F', '/', rawurlencode((string)$params[$name]));
            unset($params[$name]);
        }
        $path = '/' . implode('/', $segments);
        $path = $path === '/' ? '/' : rtrim($path, '/');
        if ($params !== []) {
            $path .= '?' . http_build_query($params);
        }
        if ($base !== '') {
            $path = rtrim($base, '/') . ($path === '/' ? '' : $path);
        }
        return $path === '' ? '/' : $path;
    }

    public static function normalizePath(string $path): string
    {
        $path = '/' . ltrim(trim($path), '/');
        $path = preg_replace('#/+#', '/', $path) ?? $path;
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }
        return $path === '' ? '/' : $path;
    }

    /**
     * @return array<int,string>
     */
    private static function segments(string $path): array
    {
        $trimmed = trim($path, '/');
        return $trimmed === '' ? [] : explode('/', $trimmed);
    }

    /**
     * @return array{0:string,1:array<int,string>}
     */
    private static function compile(string $path): array
    {
        $segments = self::segments($path);
        if ($segments === []) {
            return ['#^/$#D', []];
        }
        $regex = '^';
        $names = [];
        foreach ($segments as $segment) {
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([^}]+))?(\?)?\}$/', $segment, $m) === 1) {
                $name = $m[1];
                $constraint = str_replace('#', '\#', $m[2] ?? '[^/]+');
                $constraint = $constraint === '' ? '[^/]+' : $constraint;
                $optional = ($m[3] ?? '') === '?';
                $group = '(?P<' . $name . '>' . $constraint . ')';
                $regex .= $optional ? '(?:/' . $group . ')?' : '/' . $group;
                $names[] = $name;
            } else {
                $regex .= '/' . preg_quote($segment, '#');
            }
        }
        $regex .= '$#D';
        return ['#' . $regex, $names];
    }
}
