<?php
declare(strict_types=1);

chdir(dirname(__DIR__));

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/labpress-scaffold-' . bin2hex(random_bytes(4));
$failures = [];
$checks = 0;
$out = '';
$lintOut = '';

$run = static function (string $command, string &$output = ''): int {
    $output = '';
    $code = 0;
    exec($command . ' 2>&1', $lines, $code);
    $output = implode("\n", $lines);
    return $code;
};

$check = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures[] = $label;
    }
};

try {
    $base = $root . '/bin/make-plugin.php';
    $target = $tmp . '/scaffold-one';
    $code = $run(PHP_BINARY . ' ' . escapeshellarg($base) . ' scaffold-one --name="Scaffold One" --author="CI" --output=' . escapeshellarg($target), $out);
    $check($code === 0, 'scaffold command exits 0');
    $check(is_file($target . '/plugin.json'), 'plugin.json created');
    $check(is_file($target . '/plugin.php'), 'plugin.php created');
    $check(is_file($target . '/README.md'), 'README created');
    $check(is_file($target . '/languages/zh_CN/plugin.php'), 'zh language file created');
    $check(is_file($target . '/languages/en_US/plugin.php'), 'en language file created');

    $manifest = json_decode((string)@file_get_contents($target . '/plugin.json'), true);
    $check(is_array($manifest), 'manifest is valid JSON');
    $check(($manifest['slug'] ?? '') === 'scaffold-one', 'manifest slug');
    $check(($manifest['requires']['core'] ?? '') === '>=1.4.0-dev', 'manifest core requirement');

    $code = $run(PHP_BINARY . ' -l ' . escapeshellarg($target . '/plugin.php'), $lintOut);
    $check($code === 0, 'generated plugin.php has no syntax errors');

    $code = $run(PHP_BINARY . ' ' . escapeshellarg($root . '/tools/lint-plugin.php') . ' ' . escapeshellarg($target) . ' --strict-version-sync --strict-php-header', $lintOut);
    $check($code === 0, 'generated plugin passes lint-plugin');

    $contentTarget = $tmp . '/scaffold-content';
    $code = $run(PHP_BINARY . ' ' . escapeshellarg($base) . ' scaffold-content --output=' . escapeshellarg($contentTarget) . ' --content-type', $out);
    $check($code === 0, 'content scaffold exits 0');
    $contentManifest = json_decode((string)@file_get_contents($contentTarget . '/plugin.json'), true);
    $check(($contentManifest['content_types'][0]['key'] ?? '') === 'scaffold-content_items', 'content manifest key');
    $check(($contentManifest['content_types'][0]['table'] ?? '') === 'scaffold_content_items', 'content manifest table');
    $code = $run(PHP_BINARY . ' -l ' . escapeshellarg($contentTarget . '/plugin.php'), $lintOut);
    $check($code === 0, 'content plugin.php has no syntax errors');
} catch (Throwable $e) {
    $failures[] = 'exception: ' . $e->getMessage();
}

$remove = static function (string $path) use (&$remove): void {
    if (!file_exists($path)) {
        return;
    }
    if (is_dir($path) && !is_link($path)) {
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $remove($path . '/' . $entry);
            }
        }
        @rmdir($path);
        return;
    }
    @unlink($path);
};
$remove($tmp);

if ($failures !== []) {
    fwrite(STDERR, 'SCAFFOLD FAIL (' . count($failures) . '/' . $checks . ')' . PHP_EOL);
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . PHP_EOL);
    }
    exit(1);
}
echo 'SCAFFOLD OK (' . $checks . " checks)\n";
