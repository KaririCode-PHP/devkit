<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The adapter does not know the output of the configured Psalm version.
 *
 * @internal
 */
final class PsalmUnsupportedVersionException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Unsupported Psalm version.', 9670);
    }

    public static function unsupported(): self
    {
        return new self();
    }
}
