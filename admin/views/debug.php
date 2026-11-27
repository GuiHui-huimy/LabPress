<?php
declare(strict_types=1);

if (!hasPermission('all')) {
    echo '<div class="card"><p>' . __('no_permission', 'admin') . '</p></div>';
    return;
}

$plugins = \LabPress\Plugin\Manager::debugInfo();
$hooks = \LabPress\Hooks::inspect();
$services = \LabPress\Services::inspect();
$translator = \LabPress\I18n\Translator::stats();
$sqlQueries = lp_sql_query_count();
$requestPath = (string)($_SERVER['REQUEST_URI'] ?? '');
$requestMethod = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
$memory = memory_get_usage(true);
$peak = memory_get_peak_usage(true);
$hookCounts = \LabPress\Hooks::collect();
$actionCount = array_sum(array_map('array_sum', $hookCounts['actions']));
$filterCount = array_sum(array_map('array_sum', $hookCounts['filters']));
?>
<div class="card">
    <div class="card-header">
        <div>
            <h3><?= __('debug_panel', 'admin') ?></h3>
            <div class="card-sub"><?= e($requestMethod . ' ' . $requestPath) ?></div>
        </div>
        <a class="btn btn-secondary btn-sm" href="?view=traces"><?= __('trace_log', 'admin') ?></a>
    </div>
    <div class="card-body">
        <div class="debug-kpis">
            <div class="debug-kpi"><span><?= __('debug_sql_queries', 'admin') ?></span><strong><?= $sqlQueries ?></strong></div>
            <div class="debug-kpi"><span><?= __('debug_hook_callbacks', 'admin') ?></span><strong><?= $actionCount + $filterCount ?></strong></div>
            <div class="debug-kpi"><span><?= __('debug_i18n_hit_rate', 'admin') ?></span><strong><?= e((string)$translator['hit_rate']) ?>%</strong></div>
            <div class="debug-kpi"><span><?= __('debug_memory', 'admin') ?></span><strong><?= e(number_format($memory / 1048576, 2)) ?> MB</strong></div>
            <div class="debug-kpi"><span><?= __('debug_peak_memory', 'admin') ?></span><strong><?= e(number_format($peak / 1048576, 2)) ?> MB</strong></div>
        </div>
        <p class="text-muted"><?= __('debug_version', 'admin') ?>: <?= e(LABPRESS_VERSION) ?> · <?= __('debug_locale', 'admin') ?>: <?= e((string)getLocale()) ?> · <?= __('debug_time', 'admin') ?>: <?= e(number_format((microtime(true) - ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true))) * 1000, 1)) ?> ms</p>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3><?= __('debug_plugins', 'admin') ?></h3></div>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>#</th>
                <th><?= __('debug_plugin_slug', 'admin') ?></th>
                <th><?= __('debug_plugin_version', 'admin') ?></th>
                <th><?= __('debug_plugin_priority', 'admin') ?></th>
                <th><?= __('debug_plugin_status', 'admin') ?></th>
                <th><?= __('debug_plugin_loaded', 'admin') ?></th>
                <th><?= __('debug_plugin_error', 'admin') ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($plugins['plugins'] as $plugin): ?>
                <tr>
                    <td><?= $plugin['load_position'] === null ? '—' : (int)$plugin['load_position'] + 1 ?></td>
                    <td><code><?= e((string)$plugin['slug']) ?></code></td>
                    <td><?= e((string)($plugin['version'] ?? '')) ?></td>
                    <td><?= (int)$plugin['priority'] ?></td>
                    <td><?= $plugin['status'] === 1 ? __('debug_status_active', 'admin') : __('debug_status_inactive', 'admin') ?></td>
                    <td><?= $plugin['loaded'] ? __('debug_loaded_yes', 'admin') : __('debug_loaded_no', 'admin') ?></td>
                    <td><?= e((string)$plugin['error']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($plugins['plugins'] === []): ?>
                <tr><td colspan="7" class="text-muted"><?= __('debug_no_plugins', 'admin') ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= __('debug_hooks', 'admin') ?></h3>
            <div class="card-sub"><?= __('debug_actions', 'admin') ?>: <?= $actionCount ?> · <?= __('debug_filters', 'admin') ?>: <?= $filterCount ?></div>
        </div>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th><?= __('debug_hook_name', 'admin') ?></th>
                <th><?= __('debug_hook_kind', 'admin') ?></th>
                <th><?= __('debug_hook_priority', 'admin') ?></th>
                <th><?= __('debug_hook_owner', 'admin') ?></th>
                <th><?= __('debug_hook_callback', 'admin') ?></th>
                <th><?= __('debug_hook_accepted', 'admin') ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach (['actions' => __('debug_actions', 'admin'), 'filters' => __('debug_filters', 'admin')] as $kind => $kindLabel): ?>
                <?php foreach (($hooks[$kind] ?? []) as $hook => $entries): ?>
                    <?php foreach ($entries as $entry): ?>
                        <tr>
                            <td><code><?= e((string)$hook) ?></code></td>
                            <td><?= e((string)$kindLabel) ?></td>
                            <td><?= (int)$entry['priority'] ?></td>
                            <td><?= e($entry['plugin'] !== '' ? $entry['plugin'] : __('debug_core', 'admin')) ?></td>
                            <td><code><?= e($entry['callback']) ?></code></td>
                            <td><?= $entry['accepted'] === null ? '*' : (int)$entry['accepted'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
            <?php if ($actionCount + $filterCount === 0): ?>
                <tr><td colspan="6" class="text-muted"><?= __('debug_no_hooks', 'admin') ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3><?= __('debug_services', 'admin') ?></h3></div>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th><?= __('debug_service_name', 'admin') ?></th>
                <th><?= __('debug_contract', 'admin') ?></th>
                <th><?= __('debug_default_impl', 'admin') ?></th>
                <th><?= __('debug_active_impl', 'admin') ?></th>
                <th><?= __('debug_providers', 'admin') ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($services as $service): ?>
                <tr>
                    <td><code><?= e($service['name']) ?></code></td>
                    <td><code><?= e($service['contract']) ?></code></td>
                    <td><?= e((string)($service['default'] ?? '—')) ?></td>
                    <td><?= e((string)($service['active'] ?? '—')) ?></td>
                    <td>
                        <?php if ($service['providers'] === []): ?>
                            <span class="text-muted">—</span>
                        <?php else: ?>
                            <?php foreach ($service['providers'] as $provider): ?>
                                <div><code><?= e($provider['label']) ?></code> · <?= (int)$provider['priority'] ?> · <?= e($provider['owner'] !== '' ? $provider['owner'] : __('debug_core', 'admin')) ?></div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3><?= __('debug_i18n', 'admin') ?></h3>
            <div class="card-sub"><?= __('debug_i18n_summary', 'admin') ?>: <?= (int)$translator['hits'] ?> / <?= (int)$translator['lookups'] ?> · <?= __('debug_i18n_misses', 'admin') ?>: <?= (int)$translator['misses'] ?></div>
        </div>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th><?= __('debug_module', 'admin') ?></th>
                <th><?= __('debug_lookups', 'admin') ?></th>
                <th><?= __('debug_hits', 'admin') ?></th>
                <th><?= __('debug_misses', 'admin') ?></th>
                <th><?= __('debug_hit_rate', 'admin') ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($translator['modules'] as $module => $values): ?>
                <tr>
                    <td><code><?= e((string)$module) ?></code></td>
                    <td><?= (int)$values['lookups'] ?></td>
                    <td><?= (int)$values['hits'] ?></td>
                    <td><?= (int)$values['misses'] ?></td>
                    <td><?= e((string)$values['hit_rate']) ?>%</td>
                </tr>
            <?php endforeach; ?>
            <?php if ($translator['modules'] === []): ?>
                <tr><td colspan="5" class="text-muted"><?= __('debug_no_data', 'admin') ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
