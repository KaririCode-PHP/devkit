<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * The evidence of a scan holds more bytes or findings than one document may.
 *
 * @internal
 */
final class EvidenceBudgetExceededException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message, public readonly int $limit)
    {
        parent::__construct($message, 9624);
    }

    public static function bytesExceeded(int $limit): self
    {
        return new self('Evidence byte budget exceeded.', $limit);
    }

    public static function findingsExceeded(int $limit): self
    {
        return new self('Evidence finding budget exceeded.', $limit);
    }
}
