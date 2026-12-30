<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * The devkit cannot write its generated files in the project.
 *
 * @internal
 */
final class DevkitDirectoryNotWritableException extends DevkitException implements Runtime
{
    private function __construct(public readonly string $path)
    {
        parent::__construct(message: \sprintf('Cannot write to "%s". Check filesystem permissions.', $path), code: 9912);
    }

    public static function atPath(string $path): self
    {
        return new self($path);
    }
}
