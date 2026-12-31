<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\TextLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TextLines::class)]
final class TextLinesTest extends TestCase
{
    #[Test]
    public function endsALineAtEachLineEndOfPhpAndMarkdown(): void
    {
        $this->assertSame(['one', 'two', 'three', '', 'four', ''], TextLines::of("one\ntwo\r\nthree\n\rfour\r"));
        $this->assertSame([''], TextLines::of(''));
    }

    #[Test]
    public function keepsTheLettersThatHoldTheByte85(): void
    {
        $this->assertSame(["\u{c5}land", "\u{43f}\u{435}\u{440}\u{435}\u{445}\u{432}\u{430}\u{442}", "\u{5168}\u{90e8}"], TextLines::of("\u{c5}land\n\u{43f}\u{435}\u{440}\u{435}\u{445}\u{432}\u{430}\u{442}\n\u{5168}\u{90e8}"));
    }
}
