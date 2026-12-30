<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * `adoption:review` was called with an unknown mode or without the arguments of one.
 *
 * @internal
 */
final class AdoptionReviewModeException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Use adoption:review --help for usage.', 9860);
    }

    public static function invalidArguments(): self
    {
        return new self();
    }
}
