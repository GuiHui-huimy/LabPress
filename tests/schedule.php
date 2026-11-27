<?php
declare(strict_types=1);

chdir(dirname(__DIR__));
require __DIR__ . '/../includes/functions.php';

use LabPress\Support\Schedule;

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures[] = $label;
    }
};

$dir = sys_get_temp_dir() . '/labpress-schedule-' . getmypid();
if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
}
Schedule::reset();
Schedule::setStatePath($dir . '/state.json');
Schedule::register('probe', static fn(): array => ['value' => 42], 60, ['owner' => 'ci', 'description' => 'Probe job']);

$before = Schedule::inspect();
$check($before !== [] && $before[0]['name'] === 'probe', 'job is registered');
$check($before[0]['last_run'] === 0, 'job starts without a run');

$result = Schedule::run('probe', true);
$check($result['ok'] === true, 'forced job run succeeds');
$check(($result['result']['value'] ?? 0) === 42, 'job result is returned');

$after = Schedule::inspect();
$check($after[0]['ok'] === true, 'state records success');
$check($after[0]['next_run'] > time(), 'next run is scheduled in the future');

$again = Schedule::run('probe');
$check($again['ok'] === false && ($again['error'] ?? '') === 'not_due', 'job does not run before it is due');
$check(Schedule::runDue() === [], 'runDue skips future jobs');

$check(Schedule::run('missing', true)['error'] === 'unknown_job', 'unknown job is rejected');
Schedule::removeOwner('ci');
$check(!Schedule::has('probe'), 'owner removal unregisters jobs');

Schedule::reset();
Schedule::setStatePath($dir . '/state-reset.json');
$check(Schedule::inspect() === [], 'reset clears the registry');

array_map('unlink', glob($dir . '/*') ?: []);
@rmdir($dir);

if ($failures !== []) {
    fwrite(STDERR, 'SCHEDULE FAIL (' . count($failures) . '/' . $checks . ")\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . "\n");
    }
    exit(1);
}
echo 'SCHEDULE OK (' . $checks . " checks)\n";
