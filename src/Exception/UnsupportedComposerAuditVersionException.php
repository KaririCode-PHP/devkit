<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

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
