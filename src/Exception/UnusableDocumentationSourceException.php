<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * A documentation source cannot be hashed, or `composer.json` cannot be read.
 *
 * @internal
 */
final class UnusableDocumentationSourceException extends RuntimeException implements Runtime
{
    private function __construct(string $message, public readonly ?string $path)
    {
        parent::__construct($message, 9754);
    }

    public static function hashUnavailable(string $path): self
    {
        return new self('Cannot hash documentation source.', $path);
    }

    public static function manifestUnreadable(): self
    {
        return new self('Cannot read composer.json.', null);
    }
}
