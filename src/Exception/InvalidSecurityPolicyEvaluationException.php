<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The policy engine received a malformed scope or more reports than one run may hold.
 *
 * @internal
 */
final class InvalidSecurityPolicyEvaluationException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Invalid policy evaluation input.', 9927);
    }

    public static function malformedScopeOrReportList(): self
    {
        return new self();
    }
}
