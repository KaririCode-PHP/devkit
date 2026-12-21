<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use RuntimeException;

/**
 * Base exception for all devkit errors.
 *
 * @since 1.0.0
 */
class DevkitException extends RuntimeException
{
    /** @deprecated Use ProjectManifestNotFoundException::atPath() at the throw site. */
    public static function projectNotDetected(string $path): self
    {
        return new self(\sprintf(
            'No composer.json found in "%s". Run from a PHP project root.',
            $path,
        ));
    }

    /** @deprecated Use InvalidProjectManifestException::atPath() at the throw site. */
    public static function invalidManifest(string $path): self
    {
        return new self(\sprintf(
            'The composer.json in "%s" is not valid JSON. Fix the file and run again.',
            $path,
        ));
    }

    /** @deprecated Use DevkitDirectoryNotWritableException::atPath() at the throw site. */
    public static function directoryNotWritable(string $path): self
    {
        return new self(\sprintf(
            'Cannot write to "%s". Check filesystem permissions.',
            $path,
        ));
    }
}
