<?php
declare(strict_types=1);

namespace LabPress\Service;

use RuntimeException;

/**
 * Raised when a service provider conflicts with an existing explicit replace.
 */
final class ServiceConflictException extends RuntimeException
{
}
