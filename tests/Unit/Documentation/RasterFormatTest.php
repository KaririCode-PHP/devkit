<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\RasterFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RasterFormat::class)]
final class RasterFormatTest extends TestCase
{
    #[Test]
    public function isNamedByTheExtensionOfAPath(): void
    {
        foreach (['a.png' => RasterFormat::Png, 'docs/a.PNG' => RasterFormat::Png, 'a.jpg' => RasterFormat::Jpeg, 'a.JPEG' => RasterFormat::Jpeg, 'a.b.webp' => RasterFormat::Webp] as $path => $format) {
            $this->assertSame($format, RasterFormat::ofPath($path), $path);
        }
        foreach (['', 'png', 'a.gif', 'a.svg', 'a.png.md', 'a.png/b'] as $path) {
            $this->assertNull(RasterFormat::ofPath($path), $path);
        }
    }

    #[Test]
    public function knowsTheSignatureThatItsBytesStartWith(): void
    {
        $signatures = [
            'png' => ["\x89PNG\r\n\x1a\n", "\x89PNG\r\n\x1a\nIHDR"],
            'jpg' => ["\xff\xd8\xff", "\xff\xd8\xff\xe0JFIF"],
            'webp' => ["RIFF\x00\x00\x00\x00WEBP", "RIFF\n\r\xff\x80WEBPVP8 "],
        ];
        $others = [
            'png' => ['', "\x89PNG", " \x89PNG\r\n\x1a\n"],
            'jpg' => ['', "\xff\xd8", "\x00\xff\xd8\xff"],
            'webp' => ['', 'RIFFWEBP', "RIFF\x00\x00\x00WEBP", "RIFF\x00\x00\x00\x00WEBM", "\nRIFF\x00\x00\x00\x00WEBP", "RIFF\x00\x00\x00\x00\x00WEBP"],
        ];
        foreach (RasterFormat::cases() as $format) {
            foreach ($signatures[$format->value] as $bytes) {
                $this->assertTrue($format->matches($bytes), $format->value . ' ' . bin2hex($bytes));
            }
            foreach ($others[$format->value] as $bytes) {
                $this->assertFalse($format->matches($bytes), $format->value . ' ' . bin2hex($bytes));
            }
        }
    }
}
