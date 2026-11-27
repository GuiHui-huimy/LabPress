<?php
declare(strict_types=1);

chdir(dirname(__DIR__));
require __DIR__ . '/../includes/functions.php';

use LabPress\Config;
use LabPress\Support\Trace;

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures[] = $label;
    }
};

$today = date('Y-m-d');
$marker = 'trace-test-' . bin2hex(random_bytes(4));

Trace::event('test.trace', $marker, 'ok', ['source' => 'tests/trace.php', 'n' => 1]);

$rows = Trace::read($today, 50, ['action' => 'test.trace']);
$found = null;
foreach ($rows as $row) {
    if (($row['target'] ?? '') === $marker) {
        $found = $row;
        break;
    }
}
$check($found !== null, 'trace event is written and readable');
$check(($found['result'] ?? '') === 'ok', 'trace result is stored');
$check(($found['context']['source'] ?? '') === 'tests/trace.php', 'trace context is stored');
$check(($found['request_id'] ?? '') !== '', 'trace request id is present');
$check(($found['actor'] ?? '') === 'guest', 'CLI actor defaults to guest');

$check(Trace::read('2026-13-40') === [], 'invalid trace date returns empty');
$check(Trace::read($today, 50, ['action' => 'test.trace', 'result' => 'denied']) === [], 'trace result filter works');
$check(in_array($today, Trace::dates(), true), 'trace dates list includes today');

$file = Trace::fileFor($today);
$check(is_file($file), 'trace file exists');
$last = is_file($file) ? trim((string)file($file)[count(file($file)) - 1]) : '';
$decoded = json_decode($last, true);
$check(is_array($decoded) && isset($decoded['ts'], $decoded['action']), 'trace file is JSONL');

$oldFeatures = Config::get('features', []);
$disabledFeatures = is_array($oldFeatures) ? $oldFeatures : [];
$disabledFeatures['trace.enabled'] = false;
Config::set('features', $disabledFeatures);
$before = count(Trace::read($today, 1000, ['action' => 'test.trace']));
Trace::event('test.trace', $marker . '-disabled', 'ok');
$after = count(Trace::read($today, 1000, ['action' => 'test.trace']));
$check($before === $after, 'trace feature switch disables writes');
Config::set('features', is_array($oldFeatures) ? $oldFeatures : []);

if ($failures !== []) {
    fwrite(STDERR, "TRACE FAILED\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . "\n");
    }
    exit(1);
}
echo 'TRACE OK (' . $checks . " checks)\n";
