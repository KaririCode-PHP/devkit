<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use RuntimeException;

/**
 * The performance scanner cannot run on the given path of the project.
 *
 * @internal
 */
final class InvalidPerformanceScanTargetException extends RuntimeException implements Configuration
{
    private function __construct(string $message, public readonly int $exitCode, public readonly ?string $path = null)
    {
        parent::__construct(message: $message, code: 9729);
    }

    public static function toolchainMissing(int $exitCode): self
    {
        return new self('The performance scanner did not complete: nikic/php-parser is not installed in .kcode/vendor; run kcode init first.', $exitCode);
    }

    public static function missingPath(int $exitCode, string $path): self
    {
        return new self(message: 'The performance scanner did not complete: no such path: ' . self::safePath($path), exitCode: $exitCode, path: $path);
    }

    public static function outsideProject(int $exitCode, string $path): self
    {
        return new self(message: 'The performance scanner did not complete: outside the project root: ' . self::safePath($path), exitCode: $exitCode, path: $path);
    }

    private static function safePath(string $path): string
    {
        return 1 === preg_match('/\A\P{C}{1,1024}\z/u', $path) ? $path : '(unprintable path)';
    }
}
