<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * Semgrep refuses the files in scope, or they cannot be read safely.
 *
 * @internal
 */
final class SemgrepUnauditableScopeException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('The scope cannot be scanned reliably.', 9661);
    }

    public static function targetRefused(): self
    {
        return new self();
    }
}
