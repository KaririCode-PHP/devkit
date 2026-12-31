<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\ValueObject\PrintableText;
use RuntimeException;

/**
 * The performance commands cannot create the directory or file of a measurement.
 *
 * @internal
 */
final class PerformanceWorkspaceException extends RuntimeException implements Runtime
{
    private function __construct(string $message, public readonly string $path)
    {
        parent::__construct(message: $message, code: 9710);
    }

    public static function parentDirectoryFailed(string $path): self
    {
        return new self('Cannot create the directory ' . PrintableText::ofPath($path)->text . '.', $path);
    }

    public static function privateDirectoryFailed(string $path): self
    {
        return new self('Cannot create a private directory in ' . PrintableText::ofPath($path)->text . '.', $path);
    }

    public static function fileWriteFailed(string $path): self
    {
        return new self('Cannot write ' . PrintableText::ofPath($path)->text . '.', $path);
    }
}
