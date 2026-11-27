<?php
declare(strict_types=1);

chdir(dirname(__DIR__));
require __DIR__ . '/../includes/functions.php';

use LabPress\Contracts\I18nInterface;
use LabPress\Contracts\MediaInterface;
use LabPress\Plugin\Manifest;
use LabPress\Service\ServiceConflictException;
use LabPress\Service\ServiceNotAvailableException;
use LabPress\Services;

final class TestI18nA implements I18nInterface
{
    public static int $calls = 0;

    public function translate(string $key, string $module = 'common', ?string $locale = null): string
    {
        self::$calls++;
        return 'A:' . $key . ':' . $module;
    }

    public function locale(): string
    {
        return 'test_A';
    }

    public function available(): array
    {
        return [['locale' => 'test_A', 'name' => 'Test A']];
    }
}

final class TestI18nB implements I18nInterface
{
    public function translate(string $key, string $module = 'common', ?string $locale = null): string
    {
        return 'B:' . $key;
    }

    public function locale(): string
    {
        return 'test_B';
    }

    public function available(): array
    {
        return [['locale' => 'test_B', 'name' => 'Test B']];
    }
}

final class TestMedia implements MediaInterface
{
    public static int $created = 0;
    public static int $tornDown = 0;

    public function __construct()
    {
        self::$created++;
    }

    public function url(string $path): string
    {
        return 'test-media/' . $path;
    }

    public function path(string $path): ?string
    {
        return null;
    }

    public function delete(string $path): bool
    {
        return false;
    }

    public function teardown(): void
    {
        self::$tornDown++;
    }
}

final class TestSearch implements \LabPress\Contracts\SearchInterface
{
    public function search(string $query, int $limit = 20, ?string $locale = null): array
    {
        return [['type' => 'test', 'id' => 1, 'title' => $query, 'snippet' => '', 'url' => '/', 'score' => 1]];
    }
}

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures[] = $label;
    }
};

// 1) Built-in defaults exist without any plugin.
Services::reset();
$check(Services::has('i18n'), 'i18n service is available');
$check(Services::has('media'), 'media service is available');
$check(Services::has('search'), 'search service is available');
$defaultI18n = Services::get('i18n');
$check($defaultI18n instanceof I18nInterface, 'default i18n implements contract');
$check(Services::get('i18n') === $defaultI18n, 'service instances are shared');

// 2) A plugin provider replaces the default and `__()` goes through it.
Services::reset();
Services::provide('i18n', TestI18nA::class, ['priority' => 10, 'plugin' => 'test-plugin']);
$customI18n = Services::get('i18n');
$check($customI18n instanceof TestI18nA, 'provider class is resolved');
$check(__('hello') === 'A:hello:common', '__() uses the i18n service');

// 3) Lower priority wins; a later higher-priority provider loses.
Services::reset();
Services::provide('i18n', TestI18nA::class, ['priority' => 20]);
Services::provide('i18n', TestI18nB::class, ['priority' => 5]);
$check(Services::get('i18n') instanceof TestI18nB, 'lower priority wins');

// 4) Factories are lazy and only run on first get().
Services::reset();
TestMedia::$created = 0;
TestMedia::$tornDown = 0;
Services::provide('media', static fn() => new TestMedia(), ['priority' => 10, 'plugin' => 'factory-plugin']);
$check(TestMedia::$created === 0, 'factory is lazy before get');
$media = Services::get('media');
$check($media instanceof TestMedia, 'factory returns contract implementation');
$check(TestMedia::$created === 1, 'factory runs once');
Services::get('media');
$check(TestMedia::$created === 1, 'factory instance is cached');
$check(Services::teardown('media'), 'teardown returns true');
$check(TestMedia::$tornDown === 1, 'provider teardown is called');

// 5) Invalid provider fails contract validation.
Services::reset();
Services::provide('i18n', \stdClass::class, ['priority' => 10]);
$contractFailed = false;
try {
    Services::get('i18n');
} catch (\RuntimeException) {
    $contractFailed = true;
}
$check($contractFailed, 'provider must implement the service contract');

// 6) Explicit replace locks the name; a plugin provide cannot override it.
Services::reset();
Services::replace('search', TestSearch::class, ['plugin' => 'config']);
$conflicted = false;
try {
    Services::provide('search', TestSearch::class, ['plugin' => 'plugin']);
} catch (ServiceConflictException) {
    $conflicted = true;
}
$check($conflicted, 'explicit replace rejects later providers');
$check(Services::get('search')->search('needle')[0]['title'] === 'needle', 'replaced search service is used');

// 7) Withdrawing a plugin removes its provider and falls back to the default.
Services::reset();
Services::provide('i18n', TestI18nA::class, ['plugin' => 'withdraw-me']);
Services::get('i18n');
Services::withdrawOwner('withdraw-me');
$check(Services::get('i18n') instanceof \LabPress\Service\CoreI18n, 'withdraw restores default provider');

// 8) Unknown service without provider is not silently null.
Services::reset();
$unknown = false;
try {
    Services::get('seo');
} catch (ServiceNotAvailableException) {
    $unknown = true;
}
$check($unknown, 'unknown service throws');

// 9) Manifest v2 accepts a services declaration.
$manifest = Manifest::fromDirectory(dirname(__DIR__) . '/plugins/footer-info', false);
$check($manifest['ok'], 'official manifest remains valid');
$check(is_array($manifest['manifest']['services']['provides'] ?? null), 'manifest exposes services.provides');
$check(is_array($manifest['manifest']['services']['replaces'] ?? null), 'manifest exposes services.replaces');

// 10) Default media service only exposes existing files under uploads/.
Services::reset();
$mediaUrl = Services::get('media')->url('/uploads/slides/cover.png');
$check($mediaUrl === 'uploads/slides/cover.png', 'default media URL normalization');
$check(Services::get('media')->path('../includes/functions.php') === null, 'media path traversal rejected');

if ($failures !== []) {
    fwrite(STDERR, "SERVICES FAILED\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . "\n");
    }
    exit(1);
}
echo 'SERVICES OK (' . $checks . " checks)\n";
