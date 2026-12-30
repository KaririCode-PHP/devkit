<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * The authorized application scan cannot start ZAP: no writable plan or no free loopback port.
 *
 * @internal
 */
final class DastStartupException extends RuntimeException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9865);
    }

    public static function planNotWritable(): self
    {
        return new self('The plan cannot be written.');
    }

    public static function noFreeLoopbackPort(): self
    {
        return new self('No free loopback port.');
    }
}
