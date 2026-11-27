<?php
declare(strict_types=1);

namespace LabPress\Contracts;

/**
 * Media storage/URL contract.
 *
 * v1.4.0 ships a local `uploads/` implementation; a plugin can replace it with
 * object storage or a CDN adapter without touching core templates.
 */
interface MediaInterface
{
    public function url(string $path): string;

    public function path(string $path): ?string;

    public function delete(string $path): bool;
}
