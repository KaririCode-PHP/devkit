<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The security configuration selects a provider that this command cannot run.
 *
 * @internal
 */
final class UnsupportedScanProviderException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Unsupported provider.', 9866);
    }

    public static function notSupported(): self
    {
        return new self();
    }
}
