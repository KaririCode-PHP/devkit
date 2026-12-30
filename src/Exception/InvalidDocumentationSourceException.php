<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use RuntimeException;

/**
 * A documentation source is a symbolic link, or `composer.json` holds no package metadata.
 *
 * @internal
 */
final class InvalidDocumentationSourceException extends RuntimeException implements Configuration
{
    private function __construct(string $message, public readonly ?string $path)
    {
        parent::__construct($message, 9755);
    }

    public static function symbolicLink(string $path): self
    {
        return new self('Documentation source cannot be a symbolic link.', $path);
    }

    public static function invalidPackageMetadata(): self
    {
        return new self('composer.json must contain package metadata.', null);
    }
}
