<?php
declare(strict_types=1);

namespace LabPress\Plugin;

use LabPress\Config;
use RuntimeException;

/**
 * Small plugin-market client.
 *
 * The registry is the built-in official endpoint (`DEFAULT_ENDPOINT`), not a
 * user-supplied URL. Package downloads are restricted to HTTPS (or localhost
 * when `market.allow_http` is enabled for development) and every byte is
 * checked against the manifest sha256 before the installer sees it.
 */
final class MarketClient
{
    /**
     * 官方插件市场清单地址。该地址随核心代码发布，后台不提供修改入口。
     * 官方市场核心上线后，只需要替换这一个常量。
     */
    public const DEFAULT_ENDPOINT = 'https://market.hui-my.lab/api/v1/plugins';

    /**
     * @return array{ok:bool,items:array<int,array<string,mixed>>,error?:string,stale?:bool}
     */
    public static function items(bool $force = false): array
    {
        $endpoint = self::endpoint();

        $cacheFile = LABPRESS_STORAGE . '/cache/market.json';
        $ttl = max(30, (int)Config::get('market.cache_ttl', 300));
        if (!$force && is_file($cacheFile) && (time() - (int)filemtime($cacheFile)) < $ttl) {
            $cached = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($cached)) {
                return ['ok' => true, 'items' => self::normalizeList($cached), 'stale' => false];
            }
        }

        $response = self::fetchJson($endpoint);
        if (!$response['ok']) {
            $stale = is_file($cacheFile) ? json_decode((string)file_get_contents($cacheFile), true) : null;
            if (is_array($stale)) {
                return ['ok' => true, 'items' => self::normalizeList($stale), 'stale' => true];
            }
            return ['ok' => false, 'items' => [], 'error' => (string)($response['error'] ?? 'market_unavailable')];
        }

        $payload = $response['data'];
        $items = self::normalizeList($payload);
        $dir = dirname($cacheFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($cacheFile, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return ['ok' => true, 'items' => $items, 'stale' => false];
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function find(string $slug, bool $force = false): ?array
    {
        $result = self::items($force);
        if (!$result['ok']) {
            return null;
        }
        foreach ($result['items'] as $item) {
            if (($item['slug'] ?? '') === strtolower(trim($slug))) {
                return $item;
            }
        }
        return null;
    }

    /**
     * @return array{ok:bool,error?:string,slug?:string,message?:string}
     */
    public static function install(string $slug): array
    {
        $item = self::find($slug, true);
        if ($item === null) {
            return ['ok' => false, 'error' => 'market_item_not_found'];
        }
        if (empty($item['can_install'])) {
            return ['ok' => false, 'error' => (string)($item['reason'] ?? 'market_not_installable')];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'curl_missing'];
        }

        $allowedHosts = self::allowedDownloadHosts();
        $download = self::download((string)$item['download_url'], $allowedHosts);
        if (empty($download['ok'])) {
            return ['ok' => false, 'error' => (string)($download['error'] ?? 'download_failed')];
        }
        $bytes = (string)$download['body'];
        if (!hash_equals((string)$item['sha256'], hash('sha256', $bytes))) {
            return ['ok' => false, 'error' => 'sha256_mismatch'];
        }

        $tmpDir = LABPRESS_STORAGE . '/tmp';
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }
        $tmp = tempnam($tmpDir, 'market_');
        if ($tmp === false) {
            return ['ok' => false, 'error' => 'tmp_unavailable'];
        }
        if (file_put_contents($tmp, $bytes) === false) {
            @unlink($tmp);
            return ['ok' => false, 'error' => 'tmp_write_failed'];
        }

        $result = \lp_install_plugin_zip($tmp);
        @unlink($tmp);
        if (empty($result['success'])) {
            return ['ok' => false, 'error' => (string)($result['error'] ?? 'install_failed')];
        }
        Manager::discover();
        return ['ok' => true, 'slug' => (string)$result['slug'], 'message' => 'installed'];
    }

    public static function endpoint(): string
    {
        return self::DEFAULT_ENDPOINT;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<int,array<string,mixed>>
     */
    private static function normalizeList(array $payload): array
    {
        $raw = $payload['plugins'] ?? $payload;
        if (!is_array($raw)) {
            return [];
        }
        $items = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $slug = strtolower(trim((string)($row['slug'] ?? '')));
            if (!preg_match('/^[a-z][a-z0-9._-]{1,63}$/', $slug)) {
                continue;
            }
            $core = trim((string)($row['requires_core'] ?? $row['min_core'] ?? '*'));
            $php = trim((string)($row['requires_php'] ?? '>=8.1'));
            $sha = strtolower(trim((string)($row['sha256'] ?? '')));
            $download = trim((string)($row['download_url'] ?? ''));
            $version = (string)($row['version'] ?? '');
            $remote = (bool)Config::get('market.remote_install', false);
            $installed = self::installedState($slug);
            $reason = '';
            if (!Dependencies::satisfies((string)LABPRESS_VERSION, $core)) {
                $reason = 'core';
            } elseif (!Dependencies::satisfies(PHP_VERSION, $php)) {
                $reason = 'php';
            } elseif (!preg_match('/^[a-f0-9]{64}$/', $sha)) {
                $reason = 'sha256';
            } elseif ($download === '' || !self::isDownloadUrlAllowed($download)) {
                $reason = 'url';
            } elseif (!$remote) {
                $reason = 'remote_disabled';
            } elseif ($installed['installed']) {
                $reason = 'installed';
            }
            $items[] = [
                'slug' => $slug,
                'name' => (string)($row['name'] ?? $slug),
                'version' => $version,
                'description' => (string)($row['description'] ?? ''),
                'author' => (string)($row['author'] ?? ''),
                'homepage' => (string)($row['homepage'] ?? ''),
                'download_url' => $download,
                'sha256' => $sha,
                'requires_core' => $core,
                'requires_php' => $php,
                'installed' => $installed['installed'],
                'active' => $installed['active'],
                'installed_version' => $installed['version'],
                'compatible' => in_array($reason, ['', 'installed', 'remote_disabled'], true),
                'can_install' => $reason === '',
                'reason' => $reason,
            ];
        }
        usort($items, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
        return $items;
    }

    /**
     * @return array{installed:bool,active:bool,version:string}
     */
    private static function installedState(string $slug): array
    {
        try {
            $stmt = \LabPress::db()->prepare('SELECT status, version FROM plugins WHERE slug = ? LIMIT 1');
            $stmt->execute([$slug]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return ['installed' => false, 'active' => false, 'version' => ''];
            }
            return [
                'installed' => true,
                'active' => (int)$row['status'] === 1,
                'version' => (string)($row['version'] ?? ''),
            ];
        } catch (\Throwable) {
            return ['installed' => false, 'active' => false, 'version' => ''];
        }
    }

    /**
     * @return array{ok:bool,data?:array<string,mixed>,error?:string}
     */
    private static function fetchJson(string $endpoint): array
    {
        if (!self::isEndpointAllowed($endpoint)) {
            return ['ok' => false, 'error' => 'market_endpoint_invalid'];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'curl_missing'];
        }
        $ch = curl_init($endpoint);
        $protocols = CURLPROTO_HTTPS;
        if ((bool)Config::get('market.allow_http', false)) {
            $protocols |= CURLPROTO_HTTP;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => $protocols,
            CURLOPT_REDIR_PROTOCOLS => $protocols,
            CURLOPT_USERAGENT => 'LabPress-Market/1.4.0',
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if (!is_string($body)) {
            return ['ok' => false, 'error' => 'market_unavailable'];
        }
        if ($status !== 200) {
            return ['ok' => false, 'error' => 'market_http_' . $status];
        }
        if (strlen($body) > 1024 * 1024) {
            return ['ok' => false, 'error' => 'market_too_large'];
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            return ['ok' => false, 'error' => 'market_invalid_json'];
        }
        return ['ok' => true, 'data' => $data];
    }

    private static function isEndpointAllowed(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if ($scheme === 'https') {
            return true;
        }
        return $scheme === 'http'
            && (bool)Config::get('market.allow_http', false)
            && in_array(strtolower((string)$parts['host']), ['127.0.0.1', 'localhost', '::1'], true);
    }

    private static function isDownloadUrlAllowed(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if ($scheme === 'https') {
            return true;
        }
        return $scheme === 'http'
            && (bool)Config::get('market.allow_http', false)
            && in_array(strtolower((string)$parts['host']), ['127.0.0.1', 'localhost', '::1'], true);
    }

    /**
     * @return array<int,string>
     */
    private static function allowedDownloadHosts(): array
    {
        $hosts = Config::get('market.allowed_hosts', []);
        if (is_string($hosts)) {
            $hosts = preg_split('/[\s,]+/', $hosts) ?: [];
        }
        $list = [];
        foreach ((array)$hosts as $host) {
            $host = strtolower(trim((string)$host));
            if ($host !== '') {
                $list[] = $host;
            }
        }
        if ($list === []) {
            $endpointHost = strtolower((string)(parse_url(self::endpoint(), PHP_URL_HOST) ?: ''));
            if ($endpointHost !== '') {
                $list[] = $endpointHost;
            }
        }
        return array_values(array_unique($list));
    }

    /**
     * Download a package with manual redirect validation, DNS pinning and a
     * 20MB cap. Returns the raw ZIP body only after all hops pass.
     *
     * @param array<int,string> $allowedHosts
     * @return array{ok:bool,body?:string,error?:string}
     */
    private static function download(string $url, array $allowedHosts): array
    {
        $current = $url;
        for ($hop = 0; $hop <= 3; $hop++) {
            $check = self::validateDownloadUrl($current, $allowedHosts);
            if (!$check['ok']) {
                return ['ok' => false, 'error' => (string)$check['error']];
            }
            $body = '';
            $tooLarge = false;
            $headers = [];
            $ch = curl_init($current);
            $port = (int)($check['port'] ?? 443);
            $options = [
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_USERAGENT => 'LabPress-Market/1.4.0',
                CURLOPT_HTTPHEADER => ['Accept: application/zip, application/octet-stream'],
                CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, &$tooLarge): int {
                    if (strlen($body) + strlen($chunk) > 20 * 1024 * 1024) {
                        $tooLarge = true;
                        return 0;
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                },
                CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                    $trimmed = trim($line);
                    if (stripos($trimmed, 'HTTP/') === 0) {
                        $headers = [];
                    } elseif (str_contains($trimmed, ':')) {
                        [$name, $value] = explode(':', $trimmed, 2);
                        $headers[strtolower(trim($name))] = trim($value);
                    }
                    return strlen($line);
                },
                CURLOPT_RESOLVE => [$check['host'] . ':' . $port . ':' . ($check['ip'] ?? '127.0.0.1')],
            ];
            if (!empty($check['ipv6'])) {
                $options[CURLOPT_RESOLVE] = [$check['host'] . ':' . $port . ':[' . $check['ip'] . ']'];
            }
            curl_setopt_array($ch, $options);
            $ok = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($tooLarge) {
                return ['ok' => false, 'error' => 'package_too_large'];
            }
            if ($ok === false) {
                return ['ok' => false, 'error' => 'download_failed'];
            }
            if ($status >= 300 && $status < 400) {
                $location = (string)($headers['location'] ?? '');
                if ($location === '' || !preg_match('#^https?://#i', $location)) {
                    return ['ok' => false, 'error' => 'bad_redirect'];
                }
                $current = $location;
                continue;
            }
            if ($status !== 200 || $body === '') {
                return ['ok' => false, 'error' => 'download_http_' . $status];
            }
            return ['ok' => true, 'body' => $body];
        }
        return ['ok' => false, 'error' => 'too_many_redirects'];
    }

    /**
     * @param array<int,string> $allowedHosts
     * @return array{ok:bool,error?:string,host?:string,ip?:string,port?:int,ipv6?:bool}
     */
    private static function validateDownloadUrl(string $url, array $allowedHosts): array
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return ['ok' => false, 'error' => 'bad_url'];
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower((string)$parts['host']);
        $port = (int)($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (!self::isDownloadUrlAllowed($url)) {
            return ['ok' => false, 'error' => 'bad_url'];
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['ok' => false, 'error' => 'bad_url'];
        }

        $allowed = false;
        foreach ($allowedHosts as $entry) {
            if (str_starts_with($entry, '*.')) {
                $suffix = substr($entry, 2);
                if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                    $allowed = true;
                    break;
                }
            } elseif ($host === $entry) {
                $allowed = true;
                break;
            }
        }
        if (!$allowed) {
            return ['ok' => false, 'error' => 'host_not_allowed'];
        }

        $ips = gethostbynamel($host) ?: [];
        $ipv6 = false;
        $aaaa = function_exists('dns_get_record') ? (dns_get_record($host, DNS_AAAA) ?: []) : [];
        foreach ($aaaa as $record) {
            if (!empty($record['ipv6'])) {
                $ips[] = (string)$record['ipv6'];
            }
        }
        if ($ips === []) {
            return ['ok' => false, 'error' => 'dns_failed'];
        }
        $localTest = (bool)Config::get('market.allow_http', false)
            && in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
        foreach ($ips as $ip) {
            if ($localTest) {
                break;
            }
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return ['ok' => false, 'error' => 'private_ip'];
            }
        }
        $first = (string)$ips[0];
        return ['ok' => true, 'host' => $host, 'ip' => $first, 'port' => $port, 'ipv6' => str_contains($first, ':')];
    }
}
