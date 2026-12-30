<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * A finding of the performance scanner is malformed.
 *
 * @internal
 */
final class InvalidPerformanceFindingException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: 9704);
    }

    public static function invalidEnvelope(): self
    {
        return new self('Invalid performance finding envelope.');
    }

    public static function unknownRule(): self
    {
        return new self('Unknown performance rule.');
    }

    public static function invalidFile(): self
    {
        return new self('Invalid performance finding file.');
    }

    public static function invalidPosition(): self
    {
        return new self('Invalid performance finding position.');
    }

    public static function invalidField(): self
    {
        return new self('Invalid performance finding field.');
    }
}
