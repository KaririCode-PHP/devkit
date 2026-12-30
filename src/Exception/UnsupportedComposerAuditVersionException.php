<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The adapter does not know the audit format of the configured Composer version.
 *
 * @internal
 */
final class UnsupportedComposerAuditVersionException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Unsupported Composer version.', 9601);
    }

    public static function unsupported(): self
    {
        return new self();
    }
}
