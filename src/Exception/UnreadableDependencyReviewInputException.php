<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The SBOM or the evidence given to a dependency review cannot be read.
 *
 * @internal
 */
final class UnreadableDependencyReviewInputException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 19444);
    }

    public static function sbom(): self
    {
        return new self('Unreadable SBOM.');
    }

    public static function evidence(): self
    {
        return new self('Unreadable evidence.');
    }
}
