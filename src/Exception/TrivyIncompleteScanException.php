<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * Trivy did not finish its scan of the image.
 *
 * @internal
 */
final class TrivyIncompleteScanException extends InvalidArgumentException implements Runtime
{
    private function __construct()
    {
        parent::__construct('Trivy did not produce an admissible result.', 9642);
    }

    public static function processDidNotComplete(): self
    {
        return new self();
    }
}
