<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * A documentation source cannot be read, or changed while it was read.
 *
 * @internal
 */
final class UnreadableDocumentationSourceException extends RuntimeException implements Runtime
{
    private function __construct(string $message, public readonly string $path)
    {
        parent::__construct($message, 9964);
    }

    public static function markdownUnreadable(string $path): self
    {
        return new self('Cannot read stable Markdown source.', $path);
    }

    public static function markdownCannotBeSplit(string $path): self
    {
        return new self('Cannot split Markdown source.', $path);
    }

    public static function exampleUnreadable(string $path): self
    {
        return new self('Cannot read stable example source.', $path);
    }

    public static function phpUnreadable(string $path): self
    {
        return new self('Cannot read stable PHP source.', $path);
    }
}
