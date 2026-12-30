<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The authorized application cannot be scanned safely.
 *
 * @internal
 */
final class ZapUnauditableApplicationException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('The application cannot be scanned reliably.', 9651);
    }

    public static function targetRefused(): self
    {
        return new self();
    }
}
