<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\ValueObject;

use KaririCode\Devkit\ValueObject\ToolVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ToolVersion::class)]
final class ToolVersionTest extends TestCase
{
    #[Test]
    #[DataProvider('texts')]
    public function isUpTo64CharactersThatStartWithALetterOrADigit(string $text, bool $valid): void
    {
        $this->assertSame($valid ? $text : null, ToolVersion::tryFrom($text)?->text);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function texts(): iterable
    {
        yield 'a release' => ['2.8.12', true];
        yield 'a branch' => ['dev-main', true];
        yield 'build metadata' => ['v1.0.0-rc.1+build_7', true];
        yield 'one character' => ['1', true];
        yield 'the longest' => ['1' . str_repeat('0', 63), true];
        yield 'one character too many' => ['1' . str_repeat('0', 64), false];
        yield 'nothing' => ['', false];
        yield 'a dot first' => ['.1', false];
        yield 'a hyphen first' => ['-1', false];
        yield 'a space' => ['1 0', false];
        yield 'a line break after it' => ["1.0\n", false];
        yield 'a slash' => ['dev-feature/x', false];
    }

    #[Test]
    public function isTheSameWhenTheTextIs(): void
    {
        $version = ToolVersion::tryFrom('1.0');
        $same = ToolVersion::tryFrom('1.0');
        $other = ToolVersion::tryFrom('1.0.0');
        $this->assertInstanceOf(ToolVersion::class, $version);
        $this->assertInstanceOf(ToolVersion::class, $same);
        $this->assertInstanceOf(ToolVersion::class, $other);

        $this->assertTrue($version->equals($same));
        $this->assertFalse($version->equals($other));
    }
}
