<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * The context an evidence document declares about its source and run is malformed.
 *
 * @internal
 */
final class InvalidDeclaredEvidenceContextException extends InvalidArgumentException implements Runtime
{
    private function __construct()
    {
        parent::__construct('Invalid evidence context.', 9621);
    }

    public static function fieldIsMalformed(): self
    {
        return new self();
    }
}
