<?php
declare(strict_types=1);

if (!defined('IS_ADMIN')) {
    exit;
}

$traceDates = \LabPress\Support\Trace::dates();
$traceDate = (string)($_GET['date'] ?? ($traceDates[0] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $traceDate)) {
    $traceDate = date('Y-m-d');
}
$traceAction = trim((string)($_GET['action'] ?? ''));
$traceResult = trim((string)($_GET['result'] ?? ''));
$traceRows = \LabPress\Support\Trace::read($traceDate, 300, [
    'action' => $traceAction,
    'result' => $traceResult,
]);
$traceFile = \LabPress\Support\Trace::fileFor($traceDate);
$traceSize = is_file($traceFile) ? (int)filesize($traceFile) : 0;
?>
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= e(__('trace_log', 'admin')) ?></h3>
            <div class="card-sub"><?= e(__('trace_help', 'admin')) ?></div>
        </div>
        <span class="badge badge-secondary"><?= e(number_format($traceSize / 1024, 1)) ?> KB</span>
    </div>
    <div class="card-body">
        <form method="get" class="trace-filters" style="display:flex;gap:10px;flex-wrap:wrap;padding:14px 18px;border-bottom:1px solid var(--c-line);">
            <input type="hidden" name="view" value="traces">
            <label>
                <span class="field-label"><?= e(__('trace_date', 'admin')) ?></span>
                <input type="date" name="date" value="<?= e($traceDate) ?>" list="trace-dates">
            </label>
            <datalist id="trace-dates">
                <?php foreach ($traceDates as $date): ?>
                    <option value="<?= e($date) ?>"></option>
                <?php endforeach; ?>
            </datalist>
            <label>
                <span class="field-label"><?= e(__('trace_action', 'admin')) ?></span>
                <input type="text" name="action" value="<?= e($traceAction) ?>" placeholder="request">
            </label>
            <label>
                <span class="field-label"><?= e(__('trace_result', 'admin')) ?></span>
                <select name="result">
                    <option value=""><?= e(__('trace_all', 'admin')) ?></option>
                    <?php foreach (['ok', 'error', 'not_found', 'denied', 'client_error'] as $result): ?>
                        <option value="<?= e($result) ?>" <?= $traceResult === $result ? 'selected' : '' ?>><?= e($result) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label style="align-self:flex-end;">
                <button class="btn btn-secondary" type="submit"><?= e(__('trace_filter', 'admin')) ?></button>
            </label>
        </form>

        <?php if ($traceRows === []): ?>
            <p class="p-4"><?= e(__('trace_empty', 'admin')) ?></p>
        <?php else: ?>
            <table class="table table-sm">
                <thead>
                <tr>
                    <th><?= e(__('trace_time', 'admin')) ?></th>
                    <th><?= e(__('trace_actor', 'admin')) ?></th>
                    <th><?= e(__('trace_action', 'admin')) ?></th>
                    <th><?= e(__('trace_target', 'admin')) ?></th>
                    <th><?= e(__('trace_result', 'admin')) ?></th>
                    <th><?= e(__('trace_context', 'admin')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($traceRows as $row): ?>
                    <?php
                    $result = (string)($row['result'] ?? '');
                    $badge = match ($result) {
                        'ok' => 'badge-success',
                        'error' => 'badge-danger',
                        'denied' => 'badge-warning',
                        'not_found' => 'badge-secondary',
                        default => 'badge-secondary',
                    };
                    $context = $row['context'] ?? [];
                    $contextJson = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if (!is_string($contextJson)) {
                        $contextJson = '';
                    }
                    if (strlen($contextJson) > 400) {
                        $contextJson = substr($contextJson, 0, 400) . '...';
                    }
                    ?>
                    <tr>
                        <td class="mono"><?= e((string)($row['ts'] ?? '')) ?></td>
                        <td><?= e((string)($row['actor'] ?? '')) ?></td>
                        <td><code><?= e((string)($row['action'] ?? '')) ?></code></td>
                        <td class="mono"><?= e((string)($row['target'] ?? '')) ?></td>
                        <td><span class="badge <?= e($badge) ?>"><?= e($result) ?></span></td>
                        <td><code class="trace-context"><?= e($contextJson) ?></code></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
