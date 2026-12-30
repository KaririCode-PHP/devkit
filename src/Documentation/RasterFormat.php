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

    /** The format that the extension of a path names, or null when it names none of them. */
    public static function ofPath(string $path): ?self
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return 'jpeg' === $extension ? self::Jpeg : self::tryFrom($extension);
    }

    /** Whether the bytes start with the signature of the format. */
    public function matches(string $bytes): bool
    {
        return match ($this) {
            self::Png => str_starts_with($bytes, "\x89PNG\r\n\x1a\n"),
            self::Jpeg => str_starts_with($bytes, "\xff\xd8\xff"),
            self::Webp => 1 === preg_match('/\ARIFF.{4}WEBP/s', $bytes),
        };
    }
}
