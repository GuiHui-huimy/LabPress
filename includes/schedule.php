<?php
declare(strict_types=1);

use LabPress\I18n\Translator;
use LabPress\Plugin\MarketClient;
use LabPress\Support\Backup;
use LabPress\Support\Schedule;

if (Schedule::has('backup')) {
    return;
}

Schedule::register('backup', static fn(): array => Backup::run(7), 86400, [
    'owner' => 'core',
    'description' => 'Create a logical database backup and keep the last 7 files.',
]);

Schedule::register('cache_warm', static function (): array {
    $languages = count(Translator::available());
    $market = [];
    if (MarketClient::endpoint() !== '') {
        $items = MarketClient::items(true);
        $market = ['ok' => $items['ok'] ?? false, 'count' => count($items['items'] ?? [])];
    }
    return ['languages' => $languages, 'market' => $market];
}, 3600, [
    'owner' => 'core',
    'description' => 'Warm locale metadata and the plugin market index.',
]);

Schedule::register('market_check', static function (): array {
    if (MarketClient::endpoint() === '') {
        return ['configured' => false];
    }
    $result = MarketClient::items(true);
    $items = $result['items'] ?? [];
    $incompatible = 0;
    foreach ($items as $item) {
        if (empty($item['compatible'])) {
            $incompatible++;
        }
    }
    return ['ok' => $result['ok'] ?? false, 'items' => count($items), 'incompatible' => $incompatible];
}, 21600, [
    'owner' => 'core',
    'description' => 'Check the market index for incompatible or unavailable packages.',
]);
