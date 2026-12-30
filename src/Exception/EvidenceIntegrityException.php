<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * An evidence document is too large, or its bytes do not match the digest carried apart from it.
 *
 * @internal
 */
final class EvidenceIntegrityException extends InvalidArgumentException implements Runtime
{
    private function __construct()
    {
        parent::__construct('Evidence integrity check failed.', 9625);
    }

    public static function documentExceedsByteBudget(): self
    {
        return new self();
    }

    public static function independentDigestIsMalformed(): self
    {
        return new self();
    }

    public static function independentDigestDoesNotMatch(): self
    {
        return new self();
    }
}
