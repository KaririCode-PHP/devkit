<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * A finding of a decoded evidence document is malformed.
 *
 * @internal
 */
final class InvalidEvidenceFindingException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9629);
    }

    public static function recordIsMalformed(): self
    {
        return new self('Invalid evidence finding.');
    }

    public static function keyIsMalformed(): self
    {
        return new self('Invalid evidence finding key.');
    }
}
