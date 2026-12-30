<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The tag of a documentation release is not a version tag.
 *
 * @internal
 */
final class InvalidDocumentationReleaseTagException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Expected a version tag such as v1.2.3.', 9969);
    }

    public static function expectedVersionTag(): self
    {
        return new self();
    }
}
