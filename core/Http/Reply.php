<?php
declare(strict_types=1);

namespace LabPress\Http;

/**
 * Response value returned by route handlers.
 *
 * The legacy `Response::json()` helper still exits for old API scripts; routed
 * handlers use this value object so the router can apply HEAD/404 policy.
 */
final class Reply
{
    /**
     * @param array<string,string> $headers
     */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = []
    ) {
        $this->status = $status >= 100 && $status <= 599 ? $status : 500;
    }

    public static function text(string $body, int $status = 200, array $headers = []): self
    {
        return new self($body, $status, ['Content-Type' => 'text/plain; charset=utf-8'] + $headers);
    }

    public static function html(string $body, int $status = 200, array $headers = []): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=utf-8'] + $headers);
    }

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            $body = '{"ok":false,"error":{"code":"E_JSON"}}';
            $status = 500;
        }
        return new self($body, $status, ['Content-Type' => 'application/json; charset=utf-8'] + $headers);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self('', $status, ['Location' => $location]);
    }

    public static function noContent(): self
    {
        return new self('', 204);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * @return array<string,string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $value) {
            if (strcasecmp($key, $name) === 0) {
                return $value;
            }
        }
        return null;
    }

    public function withBody(string $body): self
    {
        return new self($body, $this->status, $this->headers);
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
            if ($this->status === 204) {
                header_remove('Content-Type');
            }
        }
        if ($this->body !== '' && $this->status !== 204) {
            echo $this->body;
        }
    }
}
