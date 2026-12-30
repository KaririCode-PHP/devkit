<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * A documentation policy command received an unknown or repeated argument.
 *
 * @internal
 */
final class UnexpectedDocumentationPolicyArgumentException extends InvalidArgumentException implements Configuration
{
    private function __construct(public readonly string $argument)
    {
        parent::__construct('Unexpected or duplicate documentation policy argument.', 9872);
    }

    public static function unexpectedOrDuplicate(string $argument): self
    {
        return new self($argument);
    }
}
