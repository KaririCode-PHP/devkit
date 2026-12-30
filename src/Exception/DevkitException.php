<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use RuntimeException;
use Throwable;

/**
 * Lets a caller catch every failure that Devkit names, whatever its kind.
 *
 * @internal
 */
abstract class DevkitException extends RuntimeException
{
    protected function __construct(string $message, int $code, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
