<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

chdir(dirname(__DIR__));
require_once __DIR__ . '/../includes/functions.php';

use LabPress\Support\Schedule;

$command = $argv[1] ?? 'status';
$job = $argv[2] ?? '';

if ($command === 'status') {
    $jobs = Schedule::inspect();
    if ($jobs === []) {
        fwrite(STDOUT, "No scheduled jobs.\n");
        exit(0);
    }
    foreach ($jobs as $item) {
        fwrite(STDOUT, sprintf(
            "%-18s every %-6ss last=%-19s next=%-19s %s\n",
            $item['name'],
            (string)$item['interval'],
            $item['last_run'] > 0 ? date('Y-m-d H:i:s', $item['last_run']) : '-',
            $item['next_run'] > 0 ? date('Y-m-d H:i:s', $item['next_run']) : 'due',
            $item['ok'] ? 'ok' : ($item['error'] !== '' ? 'error: ' . $item['error'] : 'never run')
        ));
    }
    exit(0);
}

if ($command === 'run') {
    if ($job !== '') {
        $result = Schedule::run($job, true);
        fwrite(STDOUT, json_encode(['job' => $job] + $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
        exit(!empty($result['ok']) ? 0 : 1);
    }
    $results = Schedule::runDue(10);
    if ($results === []) {
        fwrite(STDOUT, "No due jobs.\n");
        exit(0);
    }
    fwrite(STDOUT, json_encode($results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
    $failed = array_filter($results, static fn(array $row): bool => empty($row['ok']));
    exit($failed === [] ? 0 : 1);
}

fwrite(STDERR, "Usage: php bin/schedule.php status|run [job]\n");
exit(2);
