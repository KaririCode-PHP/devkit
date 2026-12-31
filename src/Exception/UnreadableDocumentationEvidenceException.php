<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * The manifest of the documentation evidence cannot be read.
 *
 * @internal
 */
final class UnreadableDocumentationEvidenceException extends RuntimeException implements Runtime
{
    private function __construct()
    {
        parent::__construct('Cannot read stable evidence manifest.', 9962);
    }

    public static function manifestUnreadable(): self
    {
        return new self();
    }
}
