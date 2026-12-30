<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * The performance scanner failed or answered no valid report, so the source is not cleared.
 *
 * @internal
 */
final class IncompletePerformanceScanException extends RuntimeException implements Runtime
{
    private function __construct(string $message, public readonly int $exitCode)
    {
        parent::__construct(message: $message, code: 9727);
    }

    public static function executionFailed(int $exitCode): self
    {
        return new self(\sprintf('The performance scanner did not complete (exit %d).', $exitCode), $exitCode);
    }

    public static function invalidReport(int $exitCode): self
    {
        return new self('The performance scanner did not complete: invalid report.', $exitCode);
    }
}
