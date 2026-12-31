<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * The regular-expression engine stopped before it had rewritten a text.
 *
 * @internal
 */
final class PatternFailureException extends RuntimeException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9868);
    }

    public static function replacementFailed(): self
    {
        return new self('A regular expression stopped before it had rewritten the text.');
    }
}
