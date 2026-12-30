<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The adapter does not know the output of the configured Gitleaks version.
 *
 * @internal
 */
final class GitleaksUnsupportedVersionException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Unsupported Gitleaks version.', 9680);
    }

    public static function unsupported(): self
    {
        return new self();
    }
}
