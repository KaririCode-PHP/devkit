<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * Semgrep did not finish its scan.
 *
 * @internal
 */
final class SemgrepIncompleteScanException extends InvalidArgumentException implements Runtime
{
    private function __construct()
    {
        parent::__construct('Semgrep did not produce an admissible result.', 9662);
    }

    public static function processDidNotComplete(): self
    {
        return new self();
    }
}
