<?php
declare(strict_types=1);

namespace LabPress\Http;

/**
 * Small immutable-ish request object for routed PHP requests.
 *
 * It intentionally does not replace PHP's superglobals: existing pages keep
 * working, while route handlers get a predictable input surface.
 */
final class Request
{
    /** @var array<string,mixed> */
    private array $params = [];
    /** @var array<string,mixed>|null */
    private ?array $json = null;
    private bool $jsonParsed = false;

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $body
     * @param array<string,mixed> $headers
     * @param array<string,mixed> $server
     */
    public function __construct(
        private string $method,
        private string $path,
        private array $query = [],
        private array $body = [],
        private array $headers = [],
        private array $server = [],
        private string $rawBody = ''
    ) {
        $this->method = strtoupper($method);
        $this->path = self::normalizePath($path);
        $this->headers = array_change_key_case($headers, CASE_LOWER);
    }

    public static function fromGlobals(?string $basePath = null): self
    {
        $method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string)(parse_url($uri, PHP_URL_PATH) ?: '/');
        if ($basePath !== null && $basePath !== '' && $basePath !== '/') {
            $basePath = '/' . trim($basePath, '/');
            if ($path === $basePath) {
                $path = '/';
            } elseif (str_starts_with($path, $basePath . '/')) {
                $path = substr($path, strlen($basePath));
            }
        }
        $headers = [];
        if (function_exists('getallheaders')) {
            $headers = getallheaders() ?: [];
        }
        $raw = '';
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            $raw = (string)file_get_contents('php://input');
        }
        $body = $_POST;
        if ($body === [] && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $body = $decoded;
            }
        }
        return new self($method, $path, $_GET, $body, $headers, $_SERVER, $raw);
    }

    public static function create(string $method, string $path, array $query = [], array $body = []): self
    {
        return new self($method, $path, $query, $body);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @return array<string,mixed>
     */
    public function query(): array
    {
        return $this->query;
    }

    public function queryParam(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /**
     * @return array<string,mixed>
     */
    public function body(): array
    {
        return $this->body;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function rawBody(): string
    {
        return $this->rawBody;
    }

    /**
     * @return array<string,mixed>
     */
    public function json(): array
    {
        if ($this->jsonParsed) {
            return $this->json ?? [];
        }
        $this->jsonParsed = true;
        if ($this->rawBody === '') {
            return [];
        }
        $decoded = json_decode($this->rawBody, true);
        $this->json = is_array($decoded) ? $decoded : [];
        return $this->json;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $name = strtolower($name);
        $value = $this->headers[$name] ?? null;
        return $value === null ? $default : (string)$value;
    }

    public function ip(): string
    {
        $ip = (string)($this->server['REMOTE_ADDR'] ?? '');
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
    }

    public function isApi(): bool
    {
        return str_starts_with($this->path, '/api/') || $this->path === '/api';
    }

    public function wantsJson(): bool
    {
        $accept = $this->header('accept', '') ?? '';
        return $this->isApi() || str_contains($accept, 'application/json');
    }

    /**
     * @param array<string,mixed> $params
     */
    public function withParams(array $params): self
    {
        $clone = clone $this;
        $clone->params = $params;
        return $clone;
    }

    public function withPath(string $path): self
    {
        $clone = clone $this;
        $clone->path = self::normalizePath($path);
        return $clone;
    }

    /**
     * @return array<string,mixed>
     */
    public function params(): array
    {
        return $this->params;
    }

    public function param(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $default;
    }

    private static function normalizePath(string $path): string
    {
        $path = '/' . ltrim($path, '/');
        $path = preg_replace('#/+#', '/', $path) ?? $path;
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }
        return $path === '' ? '/' : $path;
    }
}
