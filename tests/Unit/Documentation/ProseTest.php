<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\MarkdownLink;
use KaririCode\Devkit\Documentation\Prose;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MarkdownLink::class)]
#[CoversClass(Prose::class)]
final class ProseTest extends TestCase
{
    #[Test]
    public function givesTheInlineLinksOfTheLinesWithoutCode(): void
    {
        $prose = new Prose([
            2 => '[one](a.md) and [two](b.md#top)',
            3 => 'a `[quoted](c.md)` and [beside](d.md)',
            5 => '[escaped](e.md) \\',
            7 => '![image](f.png) [spaced]( g.md ) [three](h.md)',
        ], false);

        $this->assertEquals(
            [new MarkdownLink('docs/x.md', 2, 'a.md'), new MarkdownLink('docs/x.md', 2, 'b.md#top'), new MarkdownLink('docs/x.md', 7, 'h.md')],
            $prose->links('docs/x.md'),
        );
        $this->assertSame([], new Prose([], false)->links('docs/x.md'));
    }

    #[Test]
    public function aLinkNamesAFileAndAnAnchor(): void
    {
        $parts = [];
        foreach (['a%20b.md#to%70#x', '#top', 'a.md', 'a.md#', '%2Fa.md', 'a%5Cb.md', 'a%00.md', '/a.md#top', 'a.md?raw', 'https://example.com/#top', 'MAILTO:a@example.com', 'a/b:c.md', '1a:b.md'] as $target) {
            $link = new MarkdownLink('README.md', 1, $target);
            $parts[$target] = [$link->isLocal, $link->file, $link->anchor];
        }

        $this->assertSame([
            'a%20b.md#to%70#x' => [true, 'a b.md', 'top#x'],
            '#top' => [true, '', 'top'],
            'a.md' => [true, 'a.md', ''],
            'a.md#' => [true, 'a.md', ''],
            '%2Fa.md' => [true, '/a.md', ''],
            'a%5Cb.md' => [true, null, ''],
            'a%00.md' => [true, null, ''],
            '/a.md#top' => [false, '/a.md', 'top'],
            'a.md?raw' => [false, 'a.md?raw', ''],
            'https://example.com/#top' => [false, 'https://example.com/', 'top'],
            'MAILTO:a@example.com' => [false, 'MAILTO:a@example.com', ''],
            'a/b:c.md' => [true, 'a/b:c.md', ''],
            '1a:b.md' => [true, '1a:b.md', ''],
        ], $parts);
    }
}
