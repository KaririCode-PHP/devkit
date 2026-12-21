<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

final class UnreadableDocumentationTraceabilityException extends RuntimeException implements Runtime
{
    private function __construct()
    {
        parent::__construct('Cannot read stable traceability manifest.', 9965);
    }

    public static function manifestUnreadable(): self
    {
        return new self();
    }
}
