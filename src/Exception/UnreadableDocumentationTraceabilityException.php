<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * The traceability manifest cannot be read.
 *
 * @internal
 */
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
