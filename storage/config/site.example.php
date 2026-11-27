<?php
/**
 * LabPress 部署配置示例（v1.2.0）。
 *
 * 复制为 storage/config/site.php 后填写；不要提交真实密码。
 * storage/config/site.php 已在 .gitignore 中忽略。
 */
return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        // 可选：本地 MySQL/MariaDB 的 Unix Socket，填写后优先于 host/port。
        'socket' => '',
        'name' => 'labpress',
        'user' => 'labpress',
        'pass' => 'change-me',
        'charset' => 'utf8mb4',
    ],
    'timezone' => 'Asia/Shanghai',
    'debug' => false,
    'session' => [
        // 留空使用 PHP 默认 PHPSESSID，避免升级后旧登录态全部失效。
        'name' => '',
        'same_site' => 'Lax',
        // null = 根据 HTTPS 自动判断
        'secure' => null,
    ],
    // v1.4.0 插件市场。endpoint 为空时市场页显示配置提示。
    'market' => [
        'endpoint' => '',
        'cache_ttl' => 300,
        // 市场安装默认关闭；确认 registry 可信后再打开。
        'remote_install' => false,
        // 允许下载插件的域名；为空时只允许 endpoint 自身的域名。
        'allowed_hosts' => [],
        // 仅本地开发：允许 http://127.0.0.1 的 registry 和下载地址。
        'allow_http' => false,
    ],
];
