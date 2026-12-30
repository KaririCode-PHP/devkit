<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * Performance evidence names an invalid command, revision or status.
 *
 * @internal
 */
final class InvalidPerformanceEvidenceException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: 9722);
    }

    public static function invalidHeader(): self
    {
        return new self('Invalid performance evidence header.');
    }
}
