<?php
// 变量 $menu 和 $view 已在 index.php 中定义
if (!isset($menu)) $menu = [];
if (!isset($view)) $view = 'dashboard';

// 读取站点名称
$siteName = LabPress::config('site_name', 'HUI-MY.LAB');

// 菜单图标（Font Awesome 6 Free，全部使用实心/线条语义图标，不用默认圆圈）
$lpMenuIcons = [
    'dashboard'    => 'fa-gauge-high',
    'publications' => 'fa-book-open',
    'slides'       => 'fa-images',
    'tools'        => 'fa-screwdriver-wrench',
    'projects'     => 'fa-diagram-project',
    'news'         => 'fa-newspaper',
    'users'        => 'fa-users',
    'settings'     => 'fa-sliders',
    'plugins'      => 'fa-puzzle-piece',
    'traces'       => 'fa-route',
    'debug'        => 'fa-bug',
    'schedule'     => 'fa-clock',
    'system-update'=> 'fa-cloud-arrow-down',
    // 子菜单
    'tool-list'          => 'fa-list-check',
    'tool-detail'        => 'fa-file-lines',
    'tool-versions'      => 'fa-code-branch',
    'project-categories' => 'fa-tags',
    'projects-list'      => 'fa-diagram-project',
    'site-config'        => 'fa-gear',
    'nav-menus'          => 'fa-bars-staggered',
    'plugins-list'       => 'fa-plug',
    'plugins-install'    => 'fa-file-arrow-up',
    'plugins-market'     => 'fa-store',
];
?>
<aside class="admin-sidebar">
    <div class="sidebar-brand">
        <a href="/">
            <span class="brand-name">LAB<span class="brand-dot" aria-hidden="true"></span>PRESS</span>
            <span class="brand-sub"><?= e($siteName) ?></span>
        </a>
        <small><?= e(__('admin_panel', 'admin')) ?></small>
    </div>
    <nav class="sidebar-nav">
        <?php foreach ($menu as $key => $item): ?>
            <?php
            // 权限检查
            $requiredPerm = $item['perm'] ?? null;
            if ($requiredPerm !== null && !hasPermission($requiredPerm)) continue;

            // 判断是否有子菜单
            $hasChildren = isset($item['children']) && is_array($item['children']);
            $isParentActive = false;
            if ($hasChildren) {
                // 如果当前视图属于某个子菜单，则父菜单高亮
                foreach ($item['children'] as $childKey => $child) {
                    $childView = $child['view'] ?? $childKey;
                    if ($view === $childView) {
                        $isParentActive = true;
                        break;
                    }
                }
            }
            $icon = $lpMenuIcons[$key] ?? 'fa-puzzle-piece';
            ?>
            <?php if ($hasChildren): ?>
                <!-- 父级菜单项（可折叠） -->
                <div class="nav-item nav-parent <?= $isParentActive ? 'active' : '' ?>"
                     data-toggle="submenu"
                     data-target="submenu-<?= $key ?>">
                    <i class="fas <?= $icon ?>"></i>
                    <span><?= e($item['title']) ?></span>
                    <i class="fas fa-chevron-down submenu-arrow"></i>
                </div>
                <div class="submenu" id="submenu-<?= $key ?>" <?= $isParentActive ? 'style="display:block;"' : '' ?>>
                    <?php foreach ($item['children'] as $childKey => $child): ?>
                        <?php
                        $childPerm = $child['perm'] ?? null;
                        if ($childPerm !== null && !hasPermission($childPerm)) continue;
                        $childView = $child['view'] ?? $childKey;
                        $childIcon = $lpMenuIcons[$childKey] ?? ($lpMenuIcons[$childView] ?? 'fa-angle-right');
                        $activeClass = ($view === $childView) ? ' active' : '';
                        ?>
                        <a href="?view=<?= e($childView) ?>" class="nav-item sub-item<?= $activeClass ?>">
                            <i class="fas <?= e($childIcon) ?>"></i>
                            <span><?= e($child['title']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <!-- 普通一级菜单项 -->
                <a href="?view=<?= e($key) ?>" class="nav-item<?= ($view === $key) ? ' active' : '' ?>">
                    <i class="fas <?= $icon ?>"></i>
                    <span><?= e($item['title']) ?></span>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>

        <a href="logout.php" class="nav-item logout-item">
            <i class="fas fa-sign-out-alt"></i>
            <span><?= e(__('logout', 'admin')) ?></span>
        </a>
    </nav>
    <div class="sidebar-version">v<?= e(LABPRESS_VERSION) ?> · <?= e(__('node_01', 'admin')) ?></div>
</aside>
