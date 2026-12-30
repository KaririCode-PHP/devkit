<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The context of a scan (revision, source digest, state and run) is malformed.
 *
 * @internal
 */
final class InvalidEvidenceContextException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Invalid evidence context.', 9620);
    }

    public static function malformed(): self
    {
        return new self();
    }
}
