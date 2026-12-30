<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * Psalm did not finish the taint analysis.
 *
 * @internal
 */
final class PsalmIncompleteScanException extends InvalidArgumentException implements Runtime
{
    private function __construct()
    {
        parent::__construct('Psalm did not produce an admissible result.', 9672);
    }

    public static function processDidNotComplete(): self
    {
        return new self();
    }
}
