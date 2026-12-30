<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * This host cannot run a provider within limits: it needs Linux and absolute paths.
 *
 * @internal
 */
final class UnsupportedBoundedExecutionEnvironmentException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Bounded execution requires Linux and absolute paths.', 9929);
    }

    public static function requiresLinuxAndAbsolutePaths(): self
    {
        return new self();
    }
}
