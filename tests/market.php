<?php
declare(strict_types=1);

chdir(dirname(__DIR__));
require __DIR__ . '/../includes/functions.php';

use LabPress\Config;
use LabPress\Plugin\MarketClient;

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures[] = $label;
    }
};

$cacheFile = LABPRESS_STORAGE . '/cache/market.json';
$oldCache = is_file($cacheFile) ? (string)file_get_contents($cacheFile) : null;
$dir = dirname($cacheFile);
if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
}

$payload = [
    'plugins' => [
        [
            'slug' => 'market-demo',
            'name' => 'Market Demo',
            'version' => '1.0.0',
            'description' => 'A compatible package.',
            'author' => 'CI',
            'download_url' => 'https://market.example/packages/market-demo.zip',
            'sha256' => str_repeat('a', 64),
            'requires_core' => '>=1.4.0-dev',
            'requires_php' => '>=8.1',
        ],
        [
            'slug' => 'market-future',
            'name' => 'Future Package',
            'version' => '2.0.0',
            'description' => 'Needs a newer core.',
            'author' => 'CI',
            'download_url' => 'https://market.example/packages/future.zip',
            'sha256' => str_repeat('b', 64),
            'requires_core' => '>=99.0.0',
        ],
        [
            'slug' => 'market-nohash',
            'name' => 'No Hash',
            'version' => '1.0.0',
            'description' => 'Missing checksum.',
            'author' => 'CI',
            'download_url' => 'https://market.example/packages/nohash.zip',
            'sha256' => '',
            'requires_core' => '>=1.4.0-dev',
        ],
        [
            'slug' => 'market-badurl',
            'name' => 'Bad URL',
            'version' => '1.0.0',
            'description' => 'Uses a non-https URL.',
            'author' => 'CI',
            'download_url' => 'http://market.example/packages/bad.zip',
            'sha256' => str_repeat('c', 64),
            'requires_core' => '>=1.4.0-dev',
        ],
        [
            'slug' => 'footer-info',
            'name' => 'Footer Info',
            'version' => '3.0.0',
            'description' => 'Already installed.',
            'author' => 'LabPress',
            'download_url' => 'https://market.example/packages/footer-info.zip',
            'sha256' => str_repeat('d', 64),
            'requires_core' => '>=1.3.0',
        ],
    ],
];

file_put_contents($cacheFile, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
Config::set('market.endpoint', 'https://market.example/registry.json');
Config::set('market.cache_ttl', 86400);
Config::set('market.remote_install', true);
Config::set('market.allow_http', false);

$result = MarketClient::items(false);
$check($result['ok'], 'market items load from cache');
$check(count($result['items']) === 5, 'market items count');
$bySlug = [];
foreach ($result['items'] as $item) {
    $bySlug[$item['slug']] = $item;
}
$check(($bySlug['market-demo']['can_install'] ?? false) === true, 'compatible item can install');
$check(($bySlug['market-future']['reason'] ?? '') === 'core', 'future core is incompatible');
$check(($bySlug['market-nohash']['reason'] ?? '') === 'sha256', 'missing sha256 is rejected');
$check(($bySlug['market-badurl']['reason'] ?? '') === 'url', 'non-https download is rejected');
$check(($bySlug['footer-info']['reason'] ?? '') === 'installed', 'installed plugin is marked');

Config::set('market.remote_install', false);
$result = MarketClient::items(false);
$check(($bySlug['market-demo']['can_install'] ?? true) === true, 'stale item map retained');
$fresh = [];
foreach ($result['items'] as $item) {
    $fresh[$item['slug']] = $item;
}
$check(($fresh['market-demo']['reason'] ?? '') === 'remote_disabled', 'remote install switch disables install');

Config::set('market.endpoint', '');
$check(MarketClient::endpoint() === '', 'empty endpoint');
$empty = MarketClient::items(false);
$check($empty['ok'] === false && ($empty['error'] ?? '') === 'market_endpoint_missing', 'missing endpoint error');

if ($oldCache === null) {
    @unlink($cacheFile);
} else {
    file_put_contents($cacheFile, $oldCache);
}

if ($failures !== []) {
    fwrite(STDERR, 'MARKET FAIL (' . count($failures) . '/' . $checks . ')' . PHP_EOL);
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . PHP_EOL);
    }
    exit(1);
}
echo 'MARKET OK (' . $checks . " checks)\n";
