<?php
declare(strict_types=1);

namespace LabPress\Support;

use LabPress\Config;
use Throwable;

/**
 * Append-only request and audit trace.
 *
 * One JSON object per line under storage/logs/trace-YYYYMMDD.jsonl. The trace
 * is intentionally generic: plugins and core can call Trace::event(), while
 * the kernel writes one `request` event at shutdown.
 */
final class Trace
{
    private static bool $started = false;
    private static float $startedAt = 0.0;
    private static string $actor = '';
    private static string $method = '';
    private static string $path = '';

    public static function start(): void
    {
        if (self::$started) {
            return;
        }
        self::$started = true;
        self::$startedAt = microtime(true);
        self::$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        self::$path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
        $user = $_SESSION['user'] ?? $_SESSION['username'] ?? null;
        self::$actor = is_string($user) && $user !== '' ? $user : 'guest';
        if (PHP_SAPI === 'cli') {
            return;
        }
        if (!Config::feature('trace.enabled', true)) {
            return;
        }
        register_shutdown_function([self::class, 'finish']);
    }

    /**
     * @param array<string,mixed> $context
     */
    public static function event(string $action, string $target = '', string $result = 'ok', array $context = []): void
    {
        if (!Config::feature('trace.enabled', true)) {
            return;
        }
        $record = [
            'ts' => date('c'),
            'request_id' => Logger::requestId(),
            'actor' => self::$actor !== '' ? self::$actor : 'guest',
            'ip' => self::ip(),
            'action' => self::clip($action, 120),
            'target' => self::clip($target, 240),
            'result' => self::clip($result, 32),
            'context' => $context,
        ];
        self::append($record);
    }

    public static function finish(): void
    {
        $status = http_response_code();
        if (!is_int($status)) {
            $status = 200;
        }
        $result = match (true) {
            $status >= 500 => 'error',
            $status === 404 => 'not_found',
            $status === 401, $status === 403 => 'denied',
            $status >= 400 => 'client_error',
            default => 'ok',
        };
        self::event('request', self::$path, $result, [
            'method' => self::$method,
            'status' => $status,
            'duration_ms' => (int)round((microtime(true) - self::$startedAt) * 1000),
            'route' => self::routeName(),
        ]);
    }

    /**
     * Read newest entries first.
     *
     * @param array{action?:string,result?:string,actor?:string} $filters
     * @return array<int,array<string,mixed>>
     */
    public static function read(string $date, int $limit = 200, array $filters = []): array
    {
        $date = trim($date);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return [];
        }
        $file = self::fileFor($date);
        if (!is_file($file)) {
            return [];
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return [];
        }
        $limit = max(1, min(1000, $limit));
        $rows = [];
        for ($i = count($lines) - 1; $i >= 0 && count($rows) < $limit; $i--) {
            $row = json_decode($lines[$i], true);
            if (!is_array($row)) {
                continue;
            }
            foreach (['action', 'result', 'actor'] as $key) {
                $needle = trim((string)($filters[$key] ?? ''));
                if ($needle !== '' && stripos((string)($row[$key] ?? ''), $needle) === false) {
                    continue 2;
                }
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * @return array<int,string>
     */
    public static function dates(): array
    {
        $files = glob(self::directory() . '/trace-*.jsonl') ?: [];
        $dates = [];
        foreach ($files as $file) {
            if (preg_match('/trace-(\d{4}-\d{2}-\d{2})\.jsonl$/', basename($file), $m)) {
                $dates[] = $m[1];
            }
        }
        rsort($dates);
        return array_values(array_unique($dates));
    }

    public static function fileFor(string $date): string
    {
        return self::directory() . '/trace-' . $date . '.jsonl';
    }

    private static function directory(): string
    {
        $storage = defined('LABPRESS_STORAGE') ? LABPRESS_STORAGE : dirname(__DIR__, 2) . '/storage';
        return rtrim($storage, '/\\') . '/logs';
    }

    /**
     * @param array<string,mixed> $record
     */
    private static function append(array $record): void
    {
        $json = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return;
        }
        $dir = self::directory();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        $file = self::fileFor(date('Y-m-d'));
        try {
            if (@file_put_contents($file, $json . PHP_EOL, FILE_APPEND | LOCK_EX) !== false) {
                @chmod($file, 0600);
            }
        } catch (Throwable) {
            // Tracing must never break the request.
        }
    }

    private static function ip(): string
    {
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
    }

    private static function clip(string $value, int $max): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $max);
        }
        return substr($value, 0, $max);
    }

    private static function routeName(): string
    {
        if (!class_exists(\LabPress\Routing\Router::class)) {
            return '';
        }
        $route = \LabPress\Routing\Router::current();
        return $route === null ? '' : $route->name();
    }
}
