<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

final class NoncanonicalEvidenceException extends InvalidArgumentException implements Runtime
{
    private function __construct()
    {
        parent::__construct('Evidence does not match recomputed canonical content.', 9626);
    }

    public static function differsFromRecomputation(): self
    {
        return new self();
    }
}
