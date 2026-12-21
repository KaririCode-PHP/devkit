<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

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
