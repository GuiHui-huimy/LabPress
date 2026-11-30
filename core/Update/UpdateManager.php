<?php
declare(strict_types=1);

namespace LabPress\Update;

use LabPress\Support\Backup;
use Throwable;
use ZipArchive;

/**
 * Core update transaction:
 *
 * 1. inspect the GitHub ZIP (path traversal, symlink, size, core layout, version)
 * 2. stage it under storage/tmp
 * 3. back up the current core tree (and database) under storage/backups
 * 4. replace core directories, preserving storage/, uploads/, plugins/ and
 *    includes/config.php
 * 5. run pending migrations
 *
 * Any failure after the replacement starts restores the file backup. Database
 * migrations are additive and are not rolled back automatically; the database
 * dump is kept next to the file backup for manual recovery.
 */
final class UpdateManager
{
    private const MAX_ZIP_BYTES = 60 * 1024 * 1024;
    private const MAX_UNPACKED_BYTES = 200 * 1024 * 1024;
    private const MAX_ENTRIES = 20000;
    private const MAX_RATIO = 120;
    private const LOCK_STALE_SECONDS = 1800;

    private const PROTECTED_TOP_LEVEL = [
        'storage',
        'uploads',
        'plugins',
        '.git',
        'node_modules',
        'vendor',
    ];

    /**
     * @return array{ok:bool,error?:string,root?:string,version?:string,files?:int,bytes?:int,sha256?:string}
     */
    public static function inspect(string $zipPath): array
    {
        if (!is_file($zipPath)) {
            return ['ok' => false, 'error' => 'zip_not_found'];
        }
        if (filesize($zipPath) > self::MAX_ZIP_BYTES) {
            return ['ok' => false, 'error' => 'package_too_large'];
        }
        if (!class_exists(ZipArchive::class)) {
            return ['ok' => false, 'error' => 'zip_extension_missing'];
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'error' => 'zip_open_failed'];
        }

        try {
            if ($zip->numFiles <= 0 || $zip->numFiles > self::MAX_ENTRIES) {
                return ['ok' => false, 'error' => 'zip_entry_count_invalid'];
            }

            $entries = [];
            $topLevels = [];
            $total = 0;
            $hasFlatBootstrap = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    return ['ok' => false, 'error' => 'zip_entry_unreadable'];
                }
                $name = str_replace('\\', '/', (string)($stat['name'] ?? ''));
                if ($name === '' || str_contains($name, "\0")) {
                    return ['ok' => false, 'error' => 'zip_entry_invalid'];
                }
                if (str_starts_with($name, '/') || preg_match('/^[A-Za-z]:\//', $name) === 1) {
                    return ['ok' => false, 'error' => 'zip_absolute_path'];
                }
                $segments = explode('/', rtrim($name, '/'));
                foreach ($segments as $segment) {
                    if ($segment === '..') {
                        return ['ok' => false, 'error' => 'zip_path_traversal'];
                    }
                }
                if (str_ends_with($name, '/')) {
                    continue;
                }

                $size = (int)($stat['size'] ?? 0);
                $compressed = (int)($stat['comp_size'] ?? 0);
                $total += $size;
                if ($total > self::MAX_UNPACKED_BYTES) {
                    return ['ok' => false, 'error' => 'package_unpacked_too_large'];
                }
                if ($compressed > 0 && $size / $compressed > self::MAX_RATIO) {
                    return ['ok' => false, 'error' => 'package_compression_ratio'];
                }

                $opsys = 0;
                $attributes = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attributes)) {
                    $mode = ($attributes >> 16) & 0xFFFF;
                    if (($mode & 0xF000) === 0xA000) {
                        return ['ok' => false, 'error' => 'package_contains_symlink'];
                    }
                }

                if ($name === 'includes/bootstrap.php') {
                    $hasFlatBootstrap = true;
                }
                $topLevels[] = $segments[0];
                $entries[] = ['name' => $name, 'index' => $i];
            }

            if ($entries === []) {
                return ['ok' => false, 'error' => 'package_empty'];
            }

            $root = '';
            if (!$hasFlatBootstrap) {
                $top = array_values(array_unique($topLevels));
                if (count($top) !== 1) {
                    return ['ok' => false, 'error' => 'package_requires_single_root'];
                }
                $root = (string)$top[0];
                if ($root === '' || $root === '.' || $root === '..' || str_contains($root, "\0")) {
                    return ['ok' => false, 'error' => 'package_root_invalid'];
                }
            }

            $prefix = $root === '' ? '' : $root . '/';
            foreach (['includes/bootstrap.php', 'index.php', 'router.php', 'core/Config.php'] as $required) {
                if ($zip->locateName($prefix . $required) === false) {
                    return ['ok' => false, 'error' => 'package_not_labpress'];
                }
            }

            $bootstrap = $zip->getFromName($prefix . 'includes/bootstrap.php');
            if (!is_string($bootstrap) || !preg_match(
                "/define\\(\\s*'LABPRESS_VERSION'\\s*,\\s*'([^']+)'\\s*\\)/",
                $bootstrap,
                $matches
            )) {
                return ['ok' => false, 'error' => 'package_version_missing'];
            }
            $version = trim((string)$matches[1]);
            if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
                return ['ok' => false, 'error' => 'package_version_invalid'];
            }

            return [
                'ok' => true,
                'root' => $root,
                'version' => $version,
                'files' => count($entries),
                'bytes' => $total,
                'sha256' => (string)hash_file('sha256', $zipPath),
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array<string,mixed>
     */
    public static function environment(): array
    {
        $backupDir = LABPRESS_STORAGE . '/backups';
        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0775, true);
        }
        return [
            'current_version' => LABPRESS_VERSION,
            'php_version' => PHP_VERSION,
            'zip_available' => class_exists(ZipArchive::class),
            'curl_available' => function_exists('curl_init'),
            'root_writable' => is_writable(LABPRESS_ROOT),
            'storage_writable' => is_writable(LABPRESS_STORAGE),
            'backup_writable' => is_dir($backupDir) && is_writable($backupDir),
            'upload_max_filesize' => (string)ini_get('upload_max_filesize'),
            'post_max_size' => (string)ini_get('post_max_size'),
            'lock' => self::lockInfo(),
            'last' => self::lastStatus(),
            'repository' => ReleaseClient::REPOSITORY,
        ];
    }

    /**
     * @return array{ok:bool,error?:string,from?:string,to?:string,tag?:string,source?:string,backup?:string,db_backup?:string,migrations?:array<int,string>,files?:int,bytes?:int,sha256?:string,partial?:bool}
     */
    public static function apply(string $zipPath, string $source = 'offline', string $tag = ''): array
    {
        @set_time_limit(300);
        $inspection = self::inspect($zipPath);
        if (!$inspection['ok']) {
            @unlink($zipPath);
            return ['ok' => false, 'error' => (string)($inspection['error'] ?? 'inspect_failed')];
        }
        $newVersion = (string)$inspection['version'];
        if (version_compare($newVersion, (string)LABPRESS_VERSION, '<=')) {
            @unlink($zipPath);
            return ['ok' => false, 'error' => 'package_not_newer'];
        }
        if (!is_writable(LABPRESS_ROOT) || !is_writable(LABPRESS_STORAGE)) {
            @unlink($zipPath);
            return ['ok' => false, 'error' => 'core_not_writable'];
        }

        $lock = self::acquireLock($newVersion, $source);
        if (!$lock['ok']) {
            return ['ok' => false, 'error' => (string)($lock['error'] ?? 'update_locked')];
        }

        $staging = '';
        $backup = [];
        $dbBackup = [];
        $replacementStarted = false;
        try {
            $staging = self::stage($zipPath, (string)$inspection['root']);
            if ($staging === '') {
                throw new \RuntimeException('stage_failed');
            }

            $backup = self::backupCore((string)LABPRESS_VERSION, $newVersion);
            if (empty($backup['ok'])) {
                throw new \RuntimeException((string)($backup['error'] ?? 'backup_failed'));
            }

            try {
                $dbBackup = Backup::run(14);
            } catch (Throwable $e) {
                throw new \RuntimeException('db_backup_failed: ' . $e->getMessage(), 0, $e);
            }

            $replacementStarted = true;
            self::replaceWithStaging($staging);
            self::removeJapanesePluginCatalogs();

            $migrations = [];
            try {
                global $pdo;
                if ($pdo instanceof \PDO) {
                    $runner = new \LabPress\Migration\Runner($pdo, LABPRESS_ROOT . '/migrations');
                    $migrations = $runner->up();
                }
            } catch (Throwable $e) {
                self::releaseLock();
                self::writeStatus([
                    'ok' => false,
                    'phase' => 'migration',
                    'from' => LABPRESS_VERSION,
                    'to' => $newVersion,
                    'source' => $source,
                    'tag' => $tag,
                    'backup' => (string)($backup['file'] ?? ''),
                    'db_backup' => (string)($dbBackup['file'] ?? ''),
                    'error' => 'migration_failed',
                    'message' => $e->getMessage(),
                    'at' => date('c'),
                ]);
                \LabPress\Support\Logger::audit('system_update', $tag, 'denied', [
                    'from' => LABPRESS_VERSION,
                    'to' => $newVersion,
                    'phase' => 'migration',
                    'error' => $e->getMessage(),
                ]);
                return [
                    'ok' => false,
                    'partial' => true,
                    'error' => 'migration_failed',
                    'from' => LABPRESS_VERSION,
                    'to' => $newVersion,
                    'backup' => (string)($backup['file'] ?? ''),
                    'db_backup' => (string)($dbBackup['file'] ?? ''),
                    'message' => $e->getMessage(),
                ];
            }

            self::releaseLock();
            $result = [
                'ok' => true,
                'from' => (string)LABPRESS_VERSION,
                'to' => $newVersion,
                'tag' => $tag,
                'source' => $source,
                'backup' => (string)($backup['file'] ?? ''),
                'db_backup' => (string)($dbBackup['file'] ?? ''),
                'migrations' => $migrations,
                'files' => (int)($inspection['files'] ?? 0),
                'bytes' => (int)($inspection['bytes'] ?? 0),
                'sha256' => (string)($inspection['sha256'] ?? ''),
            ];
            self::writeStatus($result + ['at' => date('c')]);
            \LabPress\Support\Logger::audit('system_update', $tag, 'ok', [
                'from' => LABPRESS_VERSION,
                'to' => $newVersion,
                'source' => $source,
                'backup' => $result['backup'],
                'db_backup' => $result['db_backup'],
            ]);
            return $result;
        } catch (Throwable $e) {
            if ($replacementStarted && !empty($backup['file']) && is_file((string)$backup['file'])) {
                @self::restoreBackup((string)$backup['file']);
            }
            self::releaseLock();
            self::writeStatus([
                'ok' => false,
                'from' => LABPRESS_VERSION,
                'to' => $newVersion,
                'source' => $source,
                'tag' => $tag,
                'error' => 'update_failed',
                'message' => $e->getMessage(),
                'at' => date('c'),
            ]);
            \LabPress\Support\Logger::audit('system_update', $tag, 'denied', [
                'from' => LABPRESS_VERSION,
                'to' => $newVersion,
                'error' => $e->getMessage(),
            ]);
            return ['ok' => false, 'error' => 'update_failed', 'message' => $e->getMessage()];
        } finally {
            if ($staging !== '') {
                self::removeDirectory($staging);
            }
            @unlink($zipPath);
        }
    }

    /**
     * @return array{ok:bool,error?:string,file?:string,bytes?:int}
     */
    public static function backupCore(string $from, string $to): array
    {
        if (!class_exists(ZipArchive::class)) {
            return ['ok' => false, 'error' => 'zip_extension_missing'];
        }
        $dir = LABPRESS_STORAGE . '/backups';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return ['ok' => false, 'error' => 'backup_dir_unavailable'];
        }
        $file = $dir . '/labpress-files-' . preg_replace('/[^0-9A-Za-z._-]/', '_', $from)
            . '-to-' . preg_replace('/[^0-9A-Za-z._-]/', '_', $to)
            . '-' . date('Ymd-His') . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return ['ok' => false, 'error' => 'backup_open_failed'];
        }
        try {
            foreach (scandir(LABPRESS_ROOT) ?: [] as $item) {
                if ($item === '.' || $item === '..' || in_array($item, self::PROTECTED_TOP_LEVEL, true)) {
                    continue;
                }
                self::addToZip($zip, LABPRESS_ROOT . '/' . $item, $item);
            }
            if (!$zip->close()) {
                @unlink($file);
                return ['ok' => false, 'error' => 'backup_close_failed'];
            }
        } catch (Throwable $e) {
            @$zip->close();
            @unlink($file);
            return ['ok' => false, 'error' => 'backup_failed: ' . $e->getMessage()];
        }
        return ['ok' => true, 'file' => $file, 'bytes' => (int)filesize($file)];
    }

    /**
     * @return array<int,array{file:string,size:int,time:int}>
     */
    public static function backups(): array
    {
        $files = glob(LABPRESS_STORAGE . '/backups/labpress-files-*.zip') ?: [];
        usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
        $items = [];
        foreach (array_slice($files, 0, 8) as $file) {
            $items[] = [
                'file' => basename($file),
                'size' => (int)filesize($file),
                'time' => (int)filemtime($file),
            ];
        }
        return $items;
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function lockInfo(): ?array
    {
        $file = self::lockFile();
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string)file_get_contents($file), true);
        return is_array($data) ? $data : ['legacy' => true, 'started_ts' => (int)filemtime($file)];
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function lastStatus(): ?array
    {
        $file = LABPRESS_STORAGE . '/update-status.json';
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string)file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }

    public static function clearStaleLock(): bool
    {
        $info = self::lockInfo();
        if ($info === null) {
            return true;
        }
        $started = (int)($info['started_ts'] ?? 0);
        if ($started > 0 && time() - $started < self::LOCK_STALE_SECONDS) {
            return false;
        }
        return @unlink(self::lockFile());
    }

    /**
     * @return array{ok:bool,error?:string}
     */
    private static function acquireLock(string $to, string $source): array
    {
        $info = self::lockInfo();
        if ($info !== null) {
            $started = (int)($info['started_ts'] ?? 0);
            if ($started > 0 && time() - $started < self::LOCK_STALE_SECONDS) {
                return ['ok' => false, 'error' => 'update_locked'];
            }
            @unlink(self::lockFile());
        }
        $file = self::lockFile();
        $data = [
            'from' => LABPRESS_VERSION,
            'to' => $to,
            'source' => $source,
            'actor' => (string)($_SESSION['user'] ?? ''),
            'started_ts' => time(),
            'started_at' => date('c'),
        ];
        if (@file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE)) === false) {
            return ['ok' => false, 'error' => 'lock_write_failed'];
        }
        return ['ok' => true];
    }

    private static function releaseLock(): void
    {
        @unlink(self::lockFile());
    }

    private static function lockFile(): string
    {
        return LABPRESS_STORAGE . '/update.lock';
    }

    /**
     * @param array<string,mixed> $status
     */
    private static function writeStatus(array $status): void
    {
        @file_put_contents(
            LABPRESS_STORAGE . '/update-status.json',
            json_encode($status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }

    private static function stage(string $zipPath, string $root): string
    {
        $dir = LABPRESS_STORAGE . '/tmp';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return '';
        }
        $staging = $dir . '/update-stage-' . date('YmdHis') . '-' . bin2hex(random_bytes(4));
        if (!mkdir($staging, 0775, true) && !is_dir($staging)) {
            return '';
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            self::removeDirectory($staging);
            return '';
        }
        $prefix = $root === '' ? '' : $root . '/';
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    continue;
                }
                $name = str_replace('\\', '/', (string)($stat['name'] ?? ''));
                if ($name === '' || str_ends_with($name, '/')) {
                    continue;
                }
                $relative = $prefix === '' ? $name : (str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : '');
                if ($relative === '' || self::isProtected($relative)) {
                    continue;
                }
                $target = $staging . '/' . $relative;
                $parent = dirname($target);
                if (!is_dir($parent) && !mkdir($parent, 0775, true) && !is_dir($parent)) {
                    throw new \RuntimeException('stage_mkdir_failed');
                }
                $stream = $zip->getStream($name);
                if ($stream === false) {
                    throw new \RuntimeException('stage_entry_unreadable');
                }
                $out = fopen($target, 'wb');
                if ($out === false) {
                    fclose($stream);
                    throw new \RuntimeException('stage_write_failed');
                }
                stream_copy_to_stream($stream, $out);
                fclose($stream);
                fclose($out);
            }
        } catch (Throwable $e) {
            $zip->close();
            self::removeDirectory($staging);
            throw $e;
        }
        $zip->close();
        return $staging;
    }

    private static function isProtected(string $relative): bool
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        foreach (self::PROTECTED_TOP_LEVEL as $top) {
            if ($relative === $top || str_starts_with($relative, $top . '/')) {
                return true;
            }
        }
        return $relative === 'includes/config.php';
    }

    private static function replaceWithStaging(string $staging): void
    {
        foreach (scandir($staging) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $source = $staging . '/' . $item;
            $target = LABPRESS_ROOT . '/' . $item;
            if (is_link($source)) {
                throw new \RuntimeException('staging_symlink');
            }
            if (is_dir($source)) {
                if ($item === 'includes') {
                    foreach (scandir($target) ?: [] as $child) {
                        if ($child === '.' || $child === '..' || $child === 'config.php') {
                            continue;
                        }
                        self::removePath($target . '/' . $child);
                    }
                } else {
                    self::removeDirectory($target);
                }
                self::copyDirectory($source, $target);
            } else {
                if (!@copy($source, $target)) {
                    throw new \RuntimeException('copy_failed: ' . $item);
                }
            }
        }
    }

    private static function copyDirectory(string $source, string $target): void
    {
        if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
            throw new \RuntimeException('mkdir_failed: ' . $target);
        }
        foreach (scandir($source) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $from = $source . '/' . $item;
            $to = $target . '/' . $item;
            if (is_link($from)) {
                throw new \RuntimeException('symlink_in_package');
            }
            if (is_dir($from)) {
                self::copyDirectory($from, $to);
            } elseif (!@copy($from, $to)) {
                throw new \RuntimeException('copy_failed: ' . $item);
            }
        }
    }

    private static function addToZip(ZipArchive $zip, string $path, string $relative): void
    {
        if ($relative === 'includes/config.php' || is_link($path)) {
            return;
        }
        if (is_dir($path)) {
            foreach (scandir($path) ?: [] as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                self::addToZip($zip, $path . '/' . $item, $relative . '/' . $item);
            }
            return;
        }
        if (is_file($path)) {
            $zip->addFile($path, $relative);
        }
    }

    private static function restoreBackup(string $backupFile): void
    {
        if (!is_file($backupFile) || !class_exists(ZipArchive::class)) {
            return;
        }
        $zip = new ZipArchive();
        if ($zip->open($backupFile) !== true) {
            return;
        }
        $zip->extractTo(LABPRESS_ROOT);
        $zip->close();
    }

    private static function removeJapanesePluginCatalogs(): void
    {
        foreach (glob(LABPRESS_ROOT . '/plugins/*/languages/ja_JP') ?: [] as $dir) {
            self::removeDirectory($dir);
        }
        foreach (glob(LABPRESS_ROOT . '/plugins/*/languages/ja_JP.php') ?: [] as $file) {
            @unlink($file);
        }
    }

    private static function removePath(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            self::removeDirectory($path);
        } else {
            @unlink($path);
        }
    }

    private static function removeDirectory(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                self::removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
