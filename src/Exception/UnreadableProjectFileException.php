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
    private function __construct(string $message, public readonly string $path)
    {
        parent::__construct(message: $message, code: 9915);
    }

    public static function atPath(string $path): self
    {
        return new self(\sprintf('Cannot read "%s". Check filesystem permissions.', $path), $path);
    }

    /** The file holds more than the devkit reads of one. */
    public static function tooLarge(string $path, int $limit): self
    {
        return new self(\sprintf('Cannot read "%s": it is larger than %d bytes.', $path, $limit), $path);
    }
}
