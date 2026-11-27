<?php
declare(strict_types=1);

namespace LabPress\Service;

use LabPress\Contracts\MediaInterface;

/**
 * Default local media implementation rooted at `uploads/`.
 */
final class CoreMedia implements MediaInterface
{
    public function url(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path));
        if ($path === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        $path = ltrim($path, '/');
        if (str_starts_with($path, 'uploads/')) {
            return $path;
        }
        return 'uploads/' . $path;
    }

    public function path(string $path): ?string
    {
        $root = $this->uploadsRoot();
        $path = trim(str_replace('\\', '/', $path));
        if ($path === '' || preg_match('#^https?://#i', $path)) {
            return null;
        }
        $relative = ltrim($path, '/');
        if (str_starts_with($relative, 'uploads/')) {
            $relative = substr($relative, 8);
        }
        $candidate = realpath($root . '/' . $relative);
        if ($candidate === false || !is_file($candidate)) {
            return null;
        }
        $root = realpath($root);
        if ($root === false || !str_starts_with($candidate, $root . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $candidate;
    }

    public function delete(string $path): bool
    {
        $file = $this->path($path);
        if ($file === null) {
            return false;
        }
        return @unlink($file);
    }

    private function uploadsRoot(): string
    {
        $root = defined('LABPRESS_ROOT') ? LABPRESS_ROOT : dirname(__DIR__, 2);
        return $root . '/uploads';
    }
}
