<?php
declare(strict_types=1);

namespace LabPress\Service;

use RuntimeException;

/**
 * Raised when a service name has no default implementation and no provider.
 */
final class ServiceNotAvailableException extends RuntimeException
{
}
