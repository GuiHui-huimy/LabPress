<?php
declare(strict_types=1);

if (!hasPermission('all')) {
    echo '<div class="card"><p>' . __('no_permission', 'admin') . '</p></div>';
    return;
}

$notice = '';
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['market_action'] ?? '') === 'install') {
    if (!lp_csrf_verify((string)($_POST['csrf_token'] ?? ''))) {
        $error = __('content_csrf_invalid', 'admin');
    } else {
        $result = \LabPress\Plugin\MarketClient::install((string)($_POST['market_slug'] ?? ''));
        if (!empty($result['ok'])) {
            $notice = __('plugin_market_install_ok', 'admin');
        } else {
            $error = __('plugin_market_install_error', 'admin') . ': ' . (string)($result['error'] ?? 'install_failed');
        }
    }
}

$market = \LabPress\Plugin\MarketClient::items(!empty($_GET['refresh']));
$items = $market['items'] ?? [];
$endpoint = \LabPress\Plugin\MarketClient::endpoint();
$reasonLabel = static function (string $reason): string {
    return match ($reason) {
        'core' => __('plugin_market_reason_core', 'admin'),
        'php' => __('plugin_market_reason_php', 'admin'),
        'sha256' => __('plugin_market_reason_sha', 'admin'),
        'url' => __('plugin_market_reason_url', 'admin'),
        'remote_disabled' => __('plugin_market_reason_remote', 'admin'),
        'installed' => __('plugin_market_reason_installed', 'admin'),
        default => __('plugin_market_reason_generic', 'admin'),
    };
};
?>
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= __('plugin_market_title', 'admin') ?></h3>
            <div class="card-sub"><?= e($endpoint !== '' ? $endpoint : __('plugin_market_endpoint_empty', 'admin')) ?></div>
        </div>
        <div style="display:flex;gap:8px;">
            <a class="btn btn-secondary" href="?view=plugins-market&refresh=1"><?= __('plugin_market_refresh', 'admin') ?></a>
            <a class="btn btn-secondary" href="?view=plugins"><?= __('plugin_market_installed_link', 'admin') ?></a>
        </div>
    </div>
    <div class="card-body">
        <?php if ($notice !== ''): ?>
            <p class="p-3" style="color:var(--c-strong);"><?= e($notice) ?></p>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <p class="p-3" style="color:var(--c-wine);"><?= e($error) ?></p>
        <?php endif; ?>
        <?php if ($endpoint === ''): ?>
            <p class="p-4"><?= e(__('plugin_market_configure', 'admin')) ?></p>
        <?php elseif (empty($market['ok'])): ?>
            <p class="p-4" style="color:var(--c-wine);"><?= e(__('plugin_market_unavailable', 'admin')) ?> (<?= e((string)($market['error'] ?? 'unknown')) ?>)</p>
        <?php else: ?>
            <?php if (!empty($market['stale'])): ?>
                <p class="p-3 text-muted"><?= e(__('plugin_market_stale', 'admin')) ?></p>
            <?php endif; ?>
            <?php if ($items === []): ?>
                <p class="p-4 text-muted"><?= e(__('plugin_market_no_plugins', 'admin')) ?></p>
            <?php else: ?>
                <div class="market-grid">
                    <?php foreach ($items as $item): ?>
                        <div class="market-card">
                            <div class="market-card-main">
                                <h4><?= e((string)$item['name']) ?></h4>
                                <p><?= e((string)$item['description']) ?></p>
                                <p class="market-meta">
                                    <?= e(__('plugin_version_label', 'admin')) ?> <?= e((string)$item['version']) ?>
                                    · <?= e(__('plugin_author_label', 'admin')) ?> <?= e((string)$item['author']) ?>
                                    · <?= e((string)$item['slug']) ?>
                                </p>
                                <?php if ($item['installed']): ?>
                                    <p class="market-state">
                                        <?= e($item['active'] ? __('plugin_market_active', 'admin') : __('plugin_market_installed', 'admin')) ?>
                                        <?php if ($item['installed_version'] !== ''): ?>
                                            (<?= e((string)$item['installed_version']) ?>)
                                        <?php endif; ?>
                                    </p>
                                <?php elseif (!$item['can_install']): ?>
                                    <p class="market-state market-warn"><?= e($reasonLabel((string)$item['reason'])) ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="market-card-actions">
                                <?php if ($item['installed']): ?>
                                    <a class="btn btn-sm btn-secondary" href="?view=plugins"><?= e(__('plugin_market_manage', 'admin')) ?></a>
                                <?php elseif ($item['can_install']): ?>
                                    <form method="post" action="?view=plugins-market">
                                        <input type="hidden" name="market_action" value="install">
                                        <input type="hidden" name="csrf_token" value="<?= e(lp_csrf_token()) ?>">
                                        <input type="hidden" name="market_slug" value="<?= e((string)$item['slug']) ?>">
                                        <button class="btn btn-sm btn-primary" type="submit" onclick="return confirm('<?= e(__('plugin_install_confirm', 'admin')) ?>');"><?= e(__('plugin_install_btn', 'admin')) ?></button>
                                    </form>
                                <?php else: ?>
                                    <button class="btn btn-sm btn-secondary" disabled><?= e(__('plugin_market_install_disabled', 'admin')) ?></button>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
