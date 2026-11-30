<?php
declare(strict_types=1);

require_once '../includes/config.php';
require_once '../includes/functions.php';
define('IS_ADMIN', true);

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}
if (!hasPermission('all')) {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: index.php?view=system-update');
    exit;
}
if (!lp_csrf_verify((string)($_POST['csrf_token'] ?? ''))) {
    $_SESSION['lp_update_flash'] = ['type' => 'error', 'key' => 'update_error_csrf'];
    header('Location: index.php?view=system-update');
    exit;
}

$action = preg_replace('/[^a-z_]/', '', (string)($_POST['update_action'] ?? ''));
$flash = static function (string $type, string $key, array $params = []): void {
    $_SESSION['lp_update_flash'] = ['type' => $type, 'key' => $key, 'params' => $params];
};

if ($action === 'clear_lock') {
    $ok = \LabPress\Update\UpdateManager::clearStaleLock();
    $flash($ok ? 'success' : 'error', $ok ? 'update_lock_cleared' : 'update_lock_active');
    header('Location: index.php?view=system-update');
    exit;
}

if ($action === 'online') {
    $tag = trim((string)($_POST['tag'] ?? ''));
    if (!preg_match('/^v?\d+\.\d+\.\d+$/', $tag)) {
        $flash('error', 'update_error_invalid_tag');
    } else {
        if (!str_starts_with($tag, 'v')) {
            $tag = 'v' . $tag;
        }
        $download = \LabPress\Update\ReleaseClient::download($tag);
        if (empty($download['ok'])) {
            $flash('error', 'update_error_download', ['error' => (string)($download['error'] ?? 'unknown')]);
        } else {
            $result = \LabPress\Update\UpdateManager::apply(
                (string)$download['path'],
                'github',
                $tag
            );
            if (!empty($result['ok'])) {
                $flash('success', 'update_success', [
                    'from' => (string)($result['from'] ?? ''),
                    'to' => (string)($result['to'] ?? ''),
                ]);
            } else {
                $flash('error', (string)($result['partial'] ?? false ? 'update_partial' : 'update_error_apply'), [
                    'error' => (string)($result['error'] ?? 'unknown'),
                    'message' => (string)($result['message'] ?? ''),
                ]);
            }
        }
    }
    header('Location: index.php?view=system-update');
    exit;
}

if ($action === 'offline') {
    $file = $_FILES['update_zip'] ?? null;
    if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $flash('error', 'update_error_upload');
    } elseif ((int)($file['size'] ?? 0) <= 0 || (int)$file['size'] > 60 * 1024 * 1024) {
        $flash('error', 'update_error_upload_size');
    } elseif (!is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
        $flash('error', 'update_error_upload');
    } else {
        $tmpDir = LABPRESS_STORAGE . '/tmp';
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }
        $tmp = tempnam($tmpDir, 'offline_update_');
        if ($tmp === false || !move_uploaded_file((string)$file['tmp_name'], $tmp)) {
            if (is_string($tmp)) {
                @unlink($tmp);
            }
            $flash('error', 'update_error_upload');
        } else {
            $result = \LabPress\Update\UpdateManager::apply($tmp, 'upload', '');
            if (!empty($result['ok'])) {
                $flash('success', 'update_success', [
                    'from' => (string)($result['from'] ?? ''),
                    'to' => (string)($result['to'] ?? ''),
                ]);
            } else {
                $flash('error', (string)($result['partial'] ?? false ? 'update_partial' : 'update_error_apply'), [
                    'error' => (string)($result['error'] ?? 'unknown'),
                    'message' => (string)($result['message'] ?? ''),
                ]);
            }
        }
    }
    header('Location: index.php?view=system-update');
    exit;
}

$flash('error', 'update_error_action');
header('Location: index.php?view=system-update');
