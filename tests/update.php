<?php
declare(strict_types=1);

chdir(dirname(__DIR__));
define('LABPRESS_ROOT', dirname(__DIR__));
define('LABPRESS_STORAGE', LABPRESS_ROOT . '/storage');
$bootstrapSource = (string)file_get_contents(LABPRESS_ROOT . '/includes/bootstrap.php');
if (!preg_match("/define\\(\\s*'LABPRESS_VERSION'\\s*,\\s*'([^']+)'\\s*\\)/", $bootstrapSource, $versionMatch)) {
    fwrite(STDERR, "UPDATE FAIL: cannot read LABPRESS_VERSION\n");
    exit(1);
}
define('LABPRESS_VERSION', $versionMatch[1]);

require LABPRESS_ROOT . '/core/Update/ReleaseClient.php';
require LABPRESS_ROOT . '/core/Update/UpdateManager.php';

use LabPress\Update\ReleaseClient;
use LabPress\Update\UpdateManager;

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures[] = $label;
    }
};

$check(ReleaseClient::normalizeVersion('v1.4.1') === '1.4.1', 'stable tag is normalized');
$check(ReleaseClient::normalizeVersion('1.4.1') === '1.4.1', 'unprefixed tag is normalized');
$check(ReleaseClient::normalizeVersion('v1.4.1-beta') === null, 'prerelease tag is ignored');

$tmpDir = LABPRESS_STORAGE . '/tmp';
if (!is_dir($tmpDir)) {
    mkdir($tmpDir, 0775, true);
}
$zipFile = $tmpDir . '/update-test-' . bin2hex(random_bytes(4)) . '.zip';

if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "UPDATE FAIL: ZipArchive is required\n");
    exit(1);
}

$zip = new ZipArchive();
if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "UPDATE FAIL: cannot create test zip\n");
    exit(1);
}
$zip->addFromString('LabPress-9.9.9/includes/bootstrap.php', "<?php\ndefine('LABPRESS_VERSION', '9.9.9');\n");
$zip->addFromString('LabPress-9.9.9/index.php', "<?php\n");
$zip->addFromString('LabPress-9.9.9/router.php', "<?php\n");
$zip->addFromString('LabPress-9.9.9/core/Config.php', "<?php\n");
$zip->addFromString('LabPress-9.9.9/languages/zh_CN/admin.php', "<?php return [];\n");
$zip->close();

$inspection = UpdateManager::inspect($zipFile);
$check(!empty($inspection['ok']), 'valid core zip is accepted');
$check(($inspection['version'] ?? '') === '9.9.9', 'version is read from bootstrap');
$check(($inspection['root'] ?? '') === 'LabPress-9.9.9', 'zip root is detected');
$check((int)($inspection['files'] ?? 0) === 5, 'zip file count is reported');

$badZip = $tmpDir . '/update-not-labpress-' . bin2hex(random_bytes(4)) . '.zip';
$zip = new ZipArchive();
$zip->open($badZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('random/readme.txt', 'not a core package');
$zip->close();
$bad = UpdateManager::inspect($badZip);
$check(empty($bad['ok']) && ($bad['error'] ?? '') === 'package_not_labpress', 'non-core zip is rejected');

@unlink($zipFile);
@unlink($badZip);

$environment = UpdateManager::environment();
$check(($environment['current_version'] ?? '') === LABPRESS_VERSION, 'environment exposes current version');
$check(array_key_exists('zip_available', $environment), 'environment reports zip support');

if ($failures !== []) {
    fwrite(STDERR, 'UPDATE FAIL (' . count($failures) . '/' . $checks . ")\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . "\n");
    }
    exit(1);
}
echo 'UPDATE OK (' . $checks . " checks)\n";
