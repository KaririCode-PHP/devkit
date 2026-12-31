<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * Composer did not finish the audit of the locked dependencies.
 *
 * @internal
 */
final class IncompleteComposerAuditException extends InvalidArgumentException implements Runtime
{
    private function __construct()
    {
        parent::__construct('Composer audit did not complete.', 9603);
    }

    public static function processDidNotComplete(): self
    {
        return new self();
    }
}
