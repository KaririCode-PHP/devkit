<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

final class BundledAgentSkillException extends RuntimeException implements Runtime
{
    private function __construct()
    {
        parent::__construct('The bundled agent skill cannot be read.', 9873);
    }

    public static function missingOrUnreadable(): self
    {
        return new self();
    }
}
