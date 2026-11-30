<?php
declare(strict_types=1);

namespace LabPress\Update;

/**
 * GitHub release/tag client for the core updater.
 *
 * Only stable `vX.Y.Z` tags are considered. The API is called with a short
 * timeout, a small response cap and an optional read-only token supplied
 * through LABPRESS_GITHUB_TOKEN (for higher rate limits).
 */
final class ReleaseClient
{
    public const REPOSITORY = 'GuiHui-huimy/LabPress';
    public const API_ROOT = 'https://api.github.com';
    public const CACHE_TTL = 300;

    /**
     * @return array{
     *   ok:bool,
     *   current:string,
     *   latest:?array{tag:string,version:string,zip_url:string,html_url:string,commit:string},
     *   update_available:bool,
     *   checked_at:string,
     *   cached:bool,
     *   stale:bool,
     *   repository:string,
     *   error?:string
     * }
     */
    public static function check(bool $force = false): array
    {
        $cacheFile = self::cacheFile();
        if (!$force && is_file($cacheFile)) {
            $cached = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($cached)
                && ($cached['current'] ?? '') === LABPRESS_VERSION
                && (time() - (int)($cached['checked_ts'] ?? 0)) < self::cacheTtl()) {
                $cached['cached'] = true;
                $cached['stale'] = false;
                return $cached;
            }
        }

        $response = self::fetchTags();
        if (!$response['ok']) {
            $stale = is_file($cacheFile) ? json_decode((string)file_get_contents($cacheFile), true) : null;
            if (is_array($stale)) {
                $stale['cached'] = true;
                $stale['stale'] = true;
                $stale['error'] = (string)($response['error'] ?? 'github_unavailable');
                return $stale;
            }
            return [
                'ok' => false,
                'current' => LABPRESS_VERSION,
                'latest' => null,
                'update_available' => false,
                'checked_at' => date('c'),
                'cached' => false,
                'stale' => false,
                'repository' => self::REPOSITORY,
                'error' => (string)($response['error'] ?? 'github_unavailable'),
            ];
        }

        $latest = self::pickLatestTag((array)$response['tags']);
        if ($latest === null) {
            return [
                'ok' => false,
                'current' => LABPRESS_VERSION,
                'latest' => null,
                'update_available' => false,
                'checked_at' => date('c'),
                'cached' => false,
                'stale' => false,
                'repository' => self::REPOSITORY,
                'error' => 'no_stable_tags',
            ];
        }

        $result = [
            'ok' => true,
            'current' => LABPRESS_VERSION,
            'latest' => $latest,
            'update_available' => version_compare((string)$latest['version'], (string)LABPRESS_VERSION, '>'),
            'checked_at' => date('c'),
            'checked_ts' => time(),
            'cached' => false,
            'stale' => false,
            'repository' => self::REPOSITORY,
        ];
        self::writeCache($result);
        return $result;
    }

    /**
     * Download a GitHub source archive for a stable tag.
     *
     * @return array{ok:bool,path?:string,bytes?:int,sha256?:string,tag?:string,error?:string}
     */
    public static function download(string $tag): array
    {
        $version = self::normalizeVersion($tag);
        if ($version === null || $tag !== 'v' . $version) {
            return ['ok' => false, 'error' => 'invalid_tag'];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'curl_missing'];
        }

        $tmpDir = LABPRESS_STORAGE . '/tmp';
        if (!is_dir($tmpDir) && !mkdir($tmpDir, 0775, true) && !is_dir($tmpDir)) {
            return ['ok' => false, 'error' => 'tmp_unavailable'];
        }
        $path = tempnam($tmpDir, 'update_');
        if ($path === false) {
            return ['ok' => false, 'error' => 'tmp_unavailable'];
        }

        $url = 'https://github.com/' . self::REPOSITORY . '/archive/refs/tags/' . rawurlencode($tag) . '.zip';
        $fp = fopen($path, 'wb');
        if ($fp === false) {
            @unlink($path);
            return ['ok' => false, 'error' => 'tmp_write_failed'];
        }

        $tooLarge = false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'LabPress-Updater/' . LABPRESS_VERSION,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use ($fp, &$tooLarge): int {
                if (ftell($fp) + strlen($chunk) > 60 * 1024 * 1024) {
                    $tooLarge = true;
                    return 0;
                }
                $written = fwrite($fp, $chunk);
                return $written === false ? 0 : $written;
            },
        ]);
        $ok = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        fclose($fp);

        if ($tooLarge) {
            @unlink($path);
            return ['ok' => false, 'error' => 'package_too_large'];
        }
        if ($ok === false || $status !== 200) {
            @unlink($path);
            return ['ok' => false, 'error' => 'download_http_' . $status];
        }
        if (!is_file($path) || filesize($path) === 0) {
            @unlink($path);
            return ['ok' => false, 'error' => 'download_empty'];
        }

        return [
            'ok' => true,
            'path' => $path,
            'bytes' => (int)filesize($path),
            'sha256' => (string)hash_file('sha256', $path),
            'tag' => $tag,
        ];
    }

    public static function normalizeVersion(string $tag): ?string
    {
        $tag = trim($tag);
        if (!preg_match('/^v?(\d+\.\d+\.\d+)$/', $tag, $matches)) {
            return null;
        }
        return $matches[1];
    }

    /**
     * @param array<int,array<string,mixed>> $tags
     * @return array{tag:string,version:string,zip_url:string,html_url:string,commit:string}|null
     */
    private static function pickLatestTag(array $tags): ?array
    {
        $best = null;
        $bestVersion = null;
        foreach ($tags as $tagRow) {
            $tag = (string)($tagRow['name'] ?? '');
            $version = self::normalizeVersion($tag);
            if ($version === null) {
                continue;
            }
            if ($bestVersion === null || version_compare($version, $bestVersion, '>')) {
                $bestVersion = $version;
                $best = [
                    'tag' => str_starts_with($tag, 'v') ? $tag : 'v' . $tag,
                    'version' => $version,
                    'zip_url' => 'https://github.com/' . self::REPOSITORY . '/archive/refs/tags/'
                        . rawurlencode(str_starts_with($tag, 'v') ? $tag : 'v' . $tag) . '.zip',
                    'html_url' => 'https://github.com/' . self::REPOSITORY . '/tree/'
                        . rawurlencode(str_starts_with($tag, 'v') ? $tag : 'v' . $tag),
                    'commit' => (string)($tagRow['commit']['sha'] ?? ''),
                ];
            }
        }
        return $best;
    }

    /**
     * @return array{ok:bool,tags?:array<int,array<string,mixed>>,error?:string}
     */
    private static function fetchTags(): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'curl_missing'];
        }
        $url = self::API_ROOT . '/repos/' . self::REPOSITORY . '/tags?per_page=100';
        $headers = [
            'Accept: application/vnd.github+json',
            'User-Agent: LabPress-Updater/' . LABPRESS_VERSION,
        ];
        $token = trim((string)getenv('LABPRESS_GITHUB_TOKEN'));
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 2,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'LabPress-Updater/' . LABPRESS_VERSION,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if (!is_string($body)) {
            return ['ok' => false, 'error' => 'github_unavailable'];
        }
        if ($status === 403 || $status === 429) {
            return ['ok' => false, 'error' => 'github_rate_limit'];
        }
        if ($status !== 200) {
            return ['ok' => false, 'error' => 'github_http_' . $status];
        }
        if (strlen($body) > 1024 * 1024) {
            return ['ok' => false, 'error' => 'github_too_large'];
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            return ['ok' => false, 'error' => 'github_invalid_json'];
        }
        return ['ok' => true, 'tags' => array_values($data)];
    }

    private static function cacheFile(): string
    {
        return LABPRESS_STORAGE . '/cache/update-check.json';
    }

    private static function cacheTtl(): int
    {
        return max(60, (int)\LabPress\Config::get('update.check_ttl', self::CACHE_TTL));
    }

    /**
     * @param array<string,mixed> $data
     */
    private static function writeCache(array $data): void
    {
        $file = self::cacheFile();
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }
        @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}

