<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use JsonException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The `composer.json` of the project is not a valid manifest.
 *
 * @internal
 */
final class InvalidProjectManifestException extends DevkitException implements Configuration
{
    private function __construct(public readonly string $path, ?JsonException $previous)
    {
        parent::__construct(message: \sprintf('The composer.json in "%s" is not valid JSON. Fix the file and run again.', $path), code: 9911, previous: $previous);
    }

    public static function atPath(string $path, ?JsonException $previous = null): self
    {
        return new self($path, $previous);
    }
}
