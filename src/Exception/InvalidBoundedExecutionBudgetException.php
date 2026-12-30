<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The time or output limit of a provider process is outside the supported range.
 *
 * @internal
 */
final class InvalidBoundedExecutionBudgetException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Invalid execution budget.', 9928);
    }

    public static function outsideSupportedRange(): self
    {
        return new self();
    }
}
