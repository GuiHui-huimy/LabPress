<?php
declare(strict_types=1);

if (!hasPermission('all')) {
    echo '<div class="card"><p>' . __('no_permission', 'admin') . '</p></div>';
    return;
}

$notice = '';
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['schedule_action'] ?? '') === 'run') {
    if (!lp_csrf_verify((string)($_POST['csrf_token'] ?? ''))) {
        $error = __('content_csrf_invalid', 'admin');
    } else {
        $result = \LabPress\Support\Schedule::run((string)($_POST['job'] ?? ''), true);
        if (!empty($result['ok'])) {
            $notice = __('schedule_run_ok', 'admin');
        } else {
            $error = __('schedule_run_error', 'admin') . ': ' . (string)($result['error'] ?? 'unknown');
        }
    }
}

$jobs = \LabPress\Support\Schedule::inspect();
$formatInterval = static function (int $seconds): string {
    if ($seconds >= 86400) {
        return (string)round($seconds / 86400, 1) . ' ' . __('schedule_days', 'admin');
    }
    if ($seconds >= 3600) {
        return (string)round($seconds / 3600, 1) . ' ' . __('schedule_hours', 'admin');
    }
    return (string)round($seconds / 60) . ' ' . __('schedule_minutes', 'admin');
};
?>
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= __('schedule_title', 'admin') ?></h3>
            <div class="card-sub"><?= __('schedule_desc', 'admin') ?></div>
        </div>
    </div>
    <?php if ($notice !== ''): ?><div class="alert alert-success"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th><?= __('schedule_job', 'admin') ?></th>
                <th><?= __('schedule_interval', 'admin') ?></th>
                <th><?= __('schedule_last', 'admin') ?></th>
                <th><?= __('schedule_next', 'admin') ?></th>
                <th><?= __('schedule_result', 'admin') ?></th>
                <th><?= __('schedule_action', 'admin') ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($jobs as $job): ?>
                <tr>
                    <td>
                        <code><?= e($job['name']) ?></code>
                        <div class="text-muted"><?= e($job['description']) ?></div>
                    </td>
                    <td><?= e($formatInterval($job['interval'])) ?></td>
                    <td><?= $job['last_run'] > 0 ? e(date('Y-m-d H:i:s', $job['last_run'])) : '—' ?></td>
                    <td><?= $job['next_run'] > 0 ? e(date('Y-m-d H:i:s', $job['next_run'])) : __('schedule_due', 'admin') ?></td>
                    <td>
                        <?php if ($job['ok']): ?>
                            <span class="text-success"><?= __('schedule_ok', 'admin') ?></span>
                            <?php if (is_array($job['result'])): ?>
                                <span class="text-muted"><?= e((string)json_encode($job['result'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></span>
                            <?php endif; ?>
                        <?php elseif ($job['error'] !== ''): ?>
                            <span class="text-danger"><?= e($job['error']) ?></span>
                        <?php else: ?>
                            <span class="text-muted"><?= __('schedule_never', 'admin') ?></span>
                        <?php endif; ?>
                        <?php if ($job['duration'] > 0): ?>
                            <span class="text-muted"> · <?= e((string)$job['duration']) ?>s</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="post" action="?view=schedule">
                            <input type="hidden" name="schedule_action" value="run">
                            <input type="hidden" name="csrf_token" value="<?= e(lp_csrf_token()) ?>">
                            <input type="hidden" name="job" value="<?= e($job['name']) ?>">
                            <button class="btn btn-sm btn-secondary" type="submit"><?= __('schedule_run', 'admin') ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($jobs === []): ?>
                <tr><td colspan="6" class="text-muted"><?= __('schedule_empty', 'admin') ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
