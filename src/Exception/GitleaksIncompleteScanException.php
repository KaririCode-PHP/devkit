<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * Gitleaks did not finish its scan, so nothing is known about the secrets of the project.
 *
 * @internal
 */
final class GitleaksIncompleteScanException extends InvalidArgumentException implements Runtime
{
    private function __construct()
    {
        parent::__construct('Gitleaks did not produce an admissible result.', 9682);
    }

    public static function processDidNotComplete(): self
    {
        return new self();
    }
}
