<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

final class UnauditableComposerLockException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('The Composer lock cannot be audited reliably.', 9602);
    }

    public static function targetRefused(): self
    {
        return new self();
    }
}
