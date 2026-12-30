<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * The devkit cannot read a file of the project that it needs.
 *
 * @internal
 */
final class UnreadableProjectFileException extends DevkitException implements Runtime
{
    private function __construct(public readonly string $path)
    {
        parent::__construct(message: \sprintf('Cannot read "%s". Check filesystem permissions.', $path), code: 9915);
    }

    public static function atPath(string $path): self
    {
        return new self($path);
    }
}
