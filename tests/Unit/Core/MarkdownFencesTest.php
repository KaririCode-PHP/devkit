<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\MarkdownFences;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MarkdownFences::class)]
final class MarkdownFencesTest extends TestCase
{
    #[Test]
    public function returnsTheClosedBlocksWithTheirInfoLinesAndBody(): void
    {
        $fence = str_repeat(\chr(96), 3);
        $blocks = MarkdownFences::blocks([
            '# Title',
            $fence . 'php',
            'echo 1;',
            $fence,
            '   ~~~~ text',
            '~~~',
            'still inside: a shorter fence does not close',
            '~~~~',
            '    ' . $fence . 'php',
            'indented by four spaces: code, not a fence',
            $fence . 'bash',
            'never closed',
        ]);

        $this->assertSame([
            ['info' => 'php', 'start' => 3, 'end' => 3, 'body' => ['echo 1;']],
            ['info' => ' text', 'start' => 6, 'end' => 7, 'body' => ['~~~', 'still inside: a shorter fence does not close']],
        ], $blocks);
    }

    #[Test]
    public function aFenceWithAnInfoStringDoesNotCloseTheOpenBlock(): void
    {
        $fence = str_repeat(\chr(96), 3);
        $blocks = MarkdownFences::blocks([$fence . 'markdown', $fence . 'php', 'inner', $fence, $fence]);

        $this->assertCount(1, $blocks);
        $this->assertSame([$fence . 'php', 'inner'], $blocks[0]['body']);
        $this->assertSame(3, $blocks[0]['end']);
    }

    #[Test]
    public function theLanguageIsTheFirstWordOfTheInfoStringInLowerCase(): void
    {
        $this->assertSame('php', MarkdownFences::language('PHP title="example.php"'));
        $this->assertSame('php', MarkdownFences::language(' php'));
        $this->assertSame('', MarkdownFences::language(''));
    }
}
