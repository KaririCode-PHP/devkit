<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * A provider's execution plan does not fit this host or the scan it belongs to.
 *
 * @internal
 */
final class InvalidSecurityExecutionPlanException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Invalid security execution plan.', 9920);
    }

    public static function incompatibleHostOrInputs(): self
    {
        return new self();
    }
}
