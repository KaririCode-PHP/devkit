<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use RuntimeException;
use Throwable;

/**
 * Abstract catch family for the named DevKit exceptions.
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
