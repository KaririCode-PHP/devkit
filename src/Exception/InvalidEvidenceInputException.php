<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

final class InvalidEvidenceInputException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9623);
    }

    public static function tooManyReports(): self
    {
        return new self('Invalid evidence reports.');
    }

    public static function reportHasWrongType(): self
    {
        return new self('Invalid evidence report.');
    }
}
