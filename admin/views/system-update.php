<?php
declare(strict_types=1);

use LabPress\Update\ReleaseClient;
use LabPress\Update\UpdateManager;

if (!hasPermission('all')) {
    echo '<div class="card"><p>' . __('no_permission', 'admin') . '</p></div>';
    return;
}

$environment = UpdateManager::environment();
$release = ReleaseClient::check(!empty($_GET['refresh']));
$lock = $environment['lock'] ?? null;
$flash = $_SESSION['lp_update_flash'] ?? null;
unset($_SESSION['lp_update_flash']);

$safeSize = static function (int $bytes): string {
    if ($bytes >= 1024 * 1024) {
        return number_format($bytes / 1024 / 1024, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
};
$releaseError = static function (string $code): string {
    return match ($code) {
        'curl_missing' => __('update_error_curl', 'admin'),
        'github_rate_limit' => __('update_error_rate_limit', 'admin'),
        'no_stable_tags' => __('update_error_no_tags', 'admin'),
        'github_unavailable', 'github_http_404' => __('update_error_github', 'admin'),
        default => $code,
    };
};
$flashText = '';
if (is_array($flash)) {
    $params = is_array($flash['params'] ?? null) ? $flash['params'] : [];
    $flashText = __((string)($flash['key'] ?? 'update_error_action'), 'admin');
    $replace = [];
    foreach ($params as $key => $value) {
        $replace['{' . $key . '}'] = (string)$value;
    }
    $flashText = strtr($flashText, $replace);
}
?>
<?php if ($flashText !== ''): ?>
    <div class="alert <?= ($flash['type'] ?? '') === 'success' ? 'alert-success' : 'alert-danger' ?>">
        <i class="fas <?= ($flash['type'] ?? '') === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle' ?>"></i>
        <span><?= e($flashText) ?></span>
    </div>
<?php endif; ?>

<?php if (is_array($lock)): ?>
    <div class="alert alert-warning">
        <i class="fas fa-lock"></i>
        <div>
            <strong><?= __('system_update_lock', 'admin') ?></strong>
            <p><?= __('system_update_lock_desc', 'admin') ?></p>
            <form method="post" action="system-update.php">
                <input type="hidden" name="csrf_token" value="<?= e(lp_csrf_token()) ?>">
                <input type="hidden" name="update_action" value="clear_lock">
                <button class="btn btn-sm btn-secondary" type="submit"><?= __('system_update_clear_lock', 'admin') ?></button>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header">
                <div>
                    <h3><?= __('system_update_title', 'admin') ?></h3>
                    <div class="card-sub"><?= __('system_update_check_desc', 'admin') ?></div>
                </div>
                <a class="btn btn-secondary" href="?view=system-update&refresh=1">
                    <i class="fas fa-sync-alt"></i> <?= __('system_update_check', 'admin') ?>
                </a>
            </div>
            <div class="card-body">
                <div class="update-version-grid">
                    <div class="update-version-box">
                        <span><?= __('system_update_current', 'admin') ?></span>
                        <strong>v<?= e((string)$environment['current_version']) ?></strong>
                    </div>
                    <div class="update-version-box">
                        <span><?= __('system_update_latest', 'admin') ?></span>
                        <strong>
                            <?php if (!empty($release['latest']['version'])): ?>
                                v<?= e((string)$release['latest']['version']) ?>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </strong>
                    </div>
                    <div class="update-version-box">
                        <span><?= __('system_update_status', 'admin') ?></span>
                        <strong class="<?= !empty($release['update_available']) ? 'update-available' : '' ?>">
                            <?php if (!empty($release['update_available'])): ?>
                                <?= __('system_update_available', 'admin') ?>
                            <?php elseif (!empty($release['ok'])): ?>
                                <?= __('system_update_up_to_date', 'admin') ?>
                            <?php else: ?>
                                <?= __('system_update_check_failed', 'admin') ?>
                            <?php endif; ?>
                        </strong>
                    </div>
                </div>

                <?php if (empty($release['ok'])): ?>
                    <p class="text-muted"><?= e($releaseError((string)($release['error'] ?? 'unknown'))) ?></p>
                <?php elseif (!empty($release['update_available']) && is_array($release['latest'])): ?>
                    <div class="update-release">
                        <div>
                            <h4><?= e((string)$release['latest']['tag']) ?></h4>
                            <p class="text-muted">
                                <?= __('system_update_repo', 'admin') ?>:
                                <a href="<?= e((string)$release['latest']['html_url']) ?>" target="_blank" rel="noopener">
                                    <?= e(ReleaseClient::REPOSITORY) ?>
                                </a>
                            </p>
                        </div>
                        <form method="post" action="system-update.php" onsubmit="return confirm('<?= e(__('system_update_confirm', 'admin')) ?>');">
                            <input type="hidden" name="csrf_token" value="<?= e(lp_csrf_token()) ?>">
                            <input type="hidden" name="update_action" value="online">
                            <input type="hidden" name="tag" value="<?= e((string)$release['latest']['tag']) ?>">
                            <button class="btn btn-primary" type="submit" <?= is_array($lock) ? 'disabled' : '' ?>>
                                <i class="fas fa-cloud-download-alt"></i> <?= __('system_update_online', 'admin') ?>
                            </button>
                        </form>
                    </div>
                    <p class="text-muted"><?= __('system_update_online_desc', 'admin') ?></p>
                <?php elseif (!empty($release['stale'])): ?>
                    <p class="text-muted"><?= __('system_update_stale', 'admin') ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h3><?= __('system_update_offline', 'admin') ?></h3>
                    <div class="card-sub"><?= __('system_update_offline_desc', 'admin') ?></div>
                </div>
            </div>
            <div class="card-body">
                <form method="post" action="system-update.php" enctype="multipart/form-data" onsubmit="return confirm('<?= e(__('system_update_confirm', 'admin')) ?>');">
                    <input type="hidden" name="csrf_token" value="<?= e(lp_csrf_token()) ?>">
                    <input type="hidden" name="update_action" value="offline">
                    <div class="form-group">
                        <label><?= __('system_update_zip', 'admin') ?></label>
                        <input type="file" name="update_zip" class="form-control-file" accept=".zip" required>
                        <small class="text-muted"><?= __('system_update_zip_help', 'admin') ?></small>
                    </div>
                    <button class="btn btn-primary" type="submit" <?= is_array($lock) ? 'disabled' : '' ?>>
                        <i class="fas fa-upload"></i> <?= __('system_update_upload', 'admin') ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header">
                <h3><?= __('system_update_backups', 'admin') ?></h3>
            </div>
            <div class="card-body">
                <?php $backups = UpdateManager::backups(); ?>
                <?php if ($backups === []): ?>
                    <p class="p-4 text-muted"><?= __('system_update_no_backups', 'admin') ?></p>
                <?php else: ?>
                    <table class="table table-sm">
                        <thead><tr><th><?= __('system_update_backup_file', 'admin') ?></th><th><?= __('system_update_size', 'admin') ?></th><th><?= __('system_update_time', 'admin') ?></th></tr></thead>
                        <tbody>
                        <?php foreach ($backups as $backup): ?>
                            <tr>
                                <td><code><?= e($backup['file']) ?></code></td>
                                <td><?= e($safeSize((int)$backup['size'])) ?></td>
                                <td><?= e(date('Y-m-d H:i:s', (int)$backup['time'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                <?php if (is_array($environment['last'] ?? null)): ?>
                    <p class="text-muted">
                        <?= __('system_update_last', 'admin') ?>:
                        <?= e((string)($environment['last']['at'] ?? '')) ?>
                        ·
                        <?= !empty($environment['last']['ok']) ? __('system_update_success', 'admin') : __('system_update_failed', 'admin') ?>
                        <?php if (!empty($environment['last']['to'])): ?>
                            (v<?= e((string)$environment['last']['to']) ?>)
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card">
            <div class="card-header"><h3><?= __('system_update_env', 'admin') ?></h3></div>
            <div class="card-body">
                <table class="table table-sm">
                    <tr><td>PHP</td><td><?= e((string)$environment['php_version']) ?></td></tr>
                    <tr><td>ZIP</td><td><span class="badge badge-<?= !empty($environment['zip_available']) ? 'success' : 'danger' ?>"><?= !empty($environment['zip_available']) ? __('system_update_yes', 'admin') : __('system_update_no', 'admin') ?></span></td></tr>
                    <tr><td>cURL</td><td><span class="badge badge-<?= !empty($environment['curl_available']) ? 'success' : 'danger' ?>"><?= !empty($environment['curl_available']) ? __('system_update_yes', 'admin') : __('system_update_no', 'admin') ?></span></td></tr>
                    <tr><td><?= __('system_update_root', 'admin') ?></td><td><?= !empty($environment['root_writable']) ? __('system_update_yes', 'admin') : __('system_update_no', 'admin') ?></td></tr>
                    <tr><td><?= __('system_update_storage', 'admin') ?></td><td><?= !empty($environment['storage_writable']) ? __('system_update_yes', 'admin') : __('system_update_no', 'admin') ?></td></tr>
                    <tr><td><?= __('system_update_upload_max', 'admin') ?></td><td><?= e((string)$environment['upload_max_filesize']) ?></td></tr>
                </table>
                <p class="text-muted"><?= __('system_update_manual_desc', 'admin') ?></p>
            </div>
        </div>
    </div>
</div>
