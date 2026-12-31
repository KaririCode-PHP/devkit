<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The policy engine received more reports than one run may hold, or something other than a list of them.
 *
 * @internal
 */
final class InvalidSecurityPolicyEvaluationException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Invalid policy evaluation input.', 9927);
    }

    public static function malformedReportList(): self
    {
        return new self();
    }
}
