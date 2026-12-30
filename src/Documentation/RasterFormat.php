<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * An image format the documentation accepts as an asset, named by the extension the portal publishes.
 *
 * @internal
 */
enum RasterFormat: string
{
    case Png = 'png';
    case Jpeg = 'jpg';
    case Webp = 'webp';

    /** The format that a file extension in lower case names, or null when it names none of them. */
    public static function ofExtension(string $extension): ?self
    {
        return 'jpeg' === $extension ? self::Jpeg : self::tryFrom($extension);
    }

    /** Whether the bytes start with the signature of the format. */
    public function matches(string $bytes): bool
    {
        return match ($this) {
            self::Png => str_starts_with($bytes, "\x89PNG\r\n\x1a\n"),
            self::Jpeg => str_starts_with($bytes, "\xff\xd8\xff"),
            self::Webp => str_starts_with($bytes, 'RIFF') && 'WEBP' === substr($bytes, 8, 4),
        };
    }
}
