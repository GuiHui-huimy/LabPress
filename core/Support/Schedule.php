<?php
declare(strict_types=1);

namespace LabPress\Support;

use RuntimeException;
use Throwable;

/**
 * Small file-backed scheduler for deployment jobs.
 *
 * Jobs are registered in code (core or a plugin boot file). State lives in
 * `storage/schedule/state.json`; each job gets a non-blocking lock so a slow
 * backup cannot overlap with the next cron tick.
 */
final class Schedule
{
    /** @var array<string,array{callback:callable,interval:int,owner:string,description:string}> */
    private static array $jobs = [];
    private static ?string $statePath = null;
    private static ?string $lockDir = null;

    public static function register(string $name, callable $callback, int $interval, array $options = []): void
    {
        $name = trim($name);
        if (!preg_match('/^[a-z][a-z0-9_.-]{1,63}$/', $name)) {
            throw new RuntimeException('Invalid schedule job name: ' . $name);
        }
        if ($interval < 60) {
            throw new RuntimeException('Schedule interval must be at least 60 seconds.');
        }
        $owner = (string)($options['owner'] ?? '');
        if ($owner === '' && class_exists(\LabPress\Plugin\Manager::class)) {
            $owner = (string)(\LabPress\Plugin\Manager::current() ?? '');
        }
        self::$jobs[$name] = [
            'callback' => $callback,
            'interval' => $interval,
            'owner' => $owner,
            'description' => (string)($options['description'] ?? ''),
        ];
    }

    public static function has(string $name): bool
    {
        return isset(self::$jobs[$name]);
    }

    public static function removeOwner(string $owner): void
    {
        foreach (self::$jobs as $name => $job) {
            if ($job['owner'] === $owner) {
                unset(self::$jobs[$name]);
            }
        }
    }

    /**
     * @return array{ok:bool,error?:string,duration?:float,result?:mixed}
     */
    public static function run(string $name, bool $force = false): array
    {
        if (!isset(self::$jobs[$name])) {
            return ['ok' => false, 'error' => 'unknown_job'];
        }
        $state = self::state();
        if (!$force && isset($state[$name]['next_run']) && (int)$state[$name]['next_run'] > time()) {
            return ['ok' => false, 'error' => 'not_due'];
        }

        $lockFile = self::lockDir() . '/' . $name . '.lock';
        $lock = fopen($lockFile, 'c+');
        if ($lock === false) {
            return ['ok' => false, 'error' => 'lock_unavailable'];
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return ['ok' => false, 'error' => 'locked'];
        }

        $job = self::$jobs[$name];
        $start = microtime(true);
        $result = null;
        $error = '';
        try {
            $result = ($job['callback'])();
        } catch (Throwable $e) {
            $error = $e->getMessage();
            Logger::exception($e, ['stage' => 'schedule', 'job' => $name]);
        }
        $duration = round(microtime(true) - $start, 3);
        $state = self::state();
        $state[$name] = [
            'last_run' => time(),
            'next_run' => time() + $job['interval'],
            'duration' => $duration,
            'ok' => $error === '',
            'error' => $error,
            'result' => is_scalar($result) || is_array($result) ? $result : ($result === null ? '' : get_debug_type($result)),
        ];
        self::save($state);
        flock($lock, LOCK_UN);
        fclose($lock);
        return ['ok' => $error === '', 'error' => $error, 'duration' => $duration, 'result' => $result];
    }

    /**
     * Run every due job, at most $limit jobs.
     *
     * @return array<int,array{job:string,ok:bool,error?:string}>
     */
    public static function runDue(int $limit = 5): array
    {
        $state = self::state();
        $due = [];
        foreach (self::$jobs as $name => $job) {
            $next = (int)($state[$name]['next_run'] ?? 0);
            if ($next <= time()) {
                $due[$name] = $next;
            }
        }
        asort($due);
        $results = [];
        foreach (array_slice(array_keys($due), 0, max(1, $limit)) as $name) {
            $results[] = ['job' => $name] + self::run($name);
        }
        return $results;
    }

    /**
     * @return array<int,array{name:string,interval:int,owner:string,description:string,last_run:int,next_run:int,ok:bool,error:string,result:mixed,duration:float}>
     */
    public static function inspect(): array
    {
        $state = self::state();
        $jobs = [];
        foreach (self::$jobs as $name => $job) {
            $row = $state[$name] ?? [];
            $jobs[] = [
                'name' => $name,
                'interval' => $job['interval'],
                'owner' => $job['owner'],
                'description' => $job['description'],
                'last_run' => (int)($row['last_run'] ?? 0),
                'next_run' => (int)($row['next_run'] ?? 0),
                'ok' => (bool)($row['ok'] ?? false),
                'error' => (string)($row['error'] ?? ''),
                'result' => $row['result'] ?? '',
                'duration' => (float)($row['duration'] ?? 0),
            ];
        }
        return $jobs;
    }

    public static function statePath(): string
    {
        return self::$statePath ?? (defined('LABPRESS_STORAGE') ? LABPRESS_STORAGE . '/schedule/state.json' : '');
    }

    public static function setStatePath(string $path): void
    {
        self::$statePath = $path;
    }

    public static function reset(): void
    {
        self::$jobs = [];
        self::$statePath = null;
        self::$lockDir = null;
    }

    private static function lockDir(): string
    {
        if (self::$lockDir !== null) {
            return self::$lockDir;
        }
        $dir = defined('LABPRESS_STORAGE') ? LABPRESS_STORAGE . '/schedule' : sys_get_temp_dir() . '/labpress-schedule';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        return self::$lockDir = $dir;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private static function state(): array
    {
        $file = self::statePath();
        if ($file === '' || !is_file($file)) {
            return [];
        }
        $decoded = json_decode((string)file_get_contents($file), true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string,array<string,mixed>> $state
     */
    private static function save(array $state): void
    {
        $file = self::statePath();
        if ($file === '') {
            throw new RuntimeException('Schedule state path is not configured.');
        }
        $dir = dirname($file);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $tmp = $file . '.tmp';
        file_put_contents($tmp, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        rename($tmp, $file);
    }
}
