<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * The performance commands cannot create the directory or file of a measurement.
 *
 * @internal
 */
final class PerformanceWorkspaceException extends RuntimeException implements Runtime
{
    private static function safePath(string $path): string
    {
        return 1 === preg_match('/\A\P{C}{1,1024}\z/u', $path) ? $path : '(unprintable path)';
    }

    private function __construct(string $message, public readonly string $path)
    {
        parent::__construct(message: $message, code: 9710);
    }

    public static function parentDirectoryFailed(string $path): self
    {
        return new self('Cannot create the directory ' . self::safePath($path) . '.', $path);
    }

    public static function privateDirectoryFailed(string $path): self
    {
        return new self('Cannot create a private directory in ' . self::safePath($path) . '.', $path);
    }

    public static function fileWriteFailed(string $path): self
    {
        return new self('Cannot write ' . self::safePath($path) . '.', $path);
    }
}
