<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\ValueObject;

use KaririCode\Devkit\ValueObject\Refusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Refusal::class)]
final class RefusalTest extends TestCase
{
    /** A path is named when a terminal can show it on one line, and left out otherwise. */
    #[Test]
    #[DataProvider('paths')]
    public function namesAPathThatATerminalCanShow(?string $path, string $reason): void
    {
        $this->assertSame($reason, Refusal::about('Cannot read it.', $path)->reason);
    }

    /** @return iterable<string, array{?string, string}> */
    public static function paths(): iterable
    {
        $unnamed = 'Cannot read it.';

        yield 'a path' => ['docs/guia de ação.md', 'Cannot read it: docs/guia de ação.md'];
        yield 'the longest path' => [str_repeat('é', 512), 'Cannot read it: ' . str_repeat('é', 512)];
        yield 'a longer path' => [str_repeat('é', 513), $unnamed];
        yield 'no path' => [null, $unnamed];
        yield 'an empty path' => ['', $unnamed];
        yield 'a line break' => ["docs/a\nb.md", $unnamed];
        yield 'an escape sequence' => ["docs/\e[2J.md", $unnamed];
        yield 'a line separator' => ["docs/a\u{2028}b.md", $unnamed];
        yield 'bytes that are not UTF-8' => ["docs/\xff.md", $unnamed];
    }
}
