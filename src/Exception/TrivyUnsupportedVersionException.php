<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The adapter does not know the output of the configured Trivy version.
 *
 * @internal
 */
final class TrivyUnsupportedVersionException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Unsupported Trivy version.', 9640);
    }

    public static function unsupported(): self
    {
        return new self();
    }
}
