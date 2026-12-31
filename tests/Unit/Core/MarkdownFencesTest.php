<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\MarkdownFences;
use KaririCode\Devkit\Documentation\FencedBlock;
use KaririCode\Devkit\Documentation\MarkdownFence;
use KaririCode\Devkit\Documentation\Prose;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MarkdownFences::class)]
#[CoversClass(FencedBlock::class)]
#[CoversClass(MarkdownFence::class)]
#[CoversClass(Prose::class)]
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

        $this->assertEquals([
            new FencedBlock('php', 3, 3, ['echo 1;']),
            new FencedBlock(' text', 6, 7, ['~~~', 'still inside: a shorter fence does not close']),
        ], $blocks);
    }

    #[Test]
    public function aFenceWithAnInfoStringDoesNotCloseTheOpenBlock(): void
    {
        $fence = str_repeat(\chr(96), 3);
        $blocks = MarkdownFences::blocks([$fence . 'markdown', $fence . 'php', 'inner', $fence, $fence]);

        $this->assertCount(1, $blocks);
        $this->assertSame([$fence . 'php', 'inner'], $blocks[0]->body);
        $this->assertSame(3, $blocks[0]->end);
    }

    #[Test]
    public function theProseIsWhatTheTextHoldsOutsideItsBlocksByLineNumber(): void
    {
        $prose = MarkdownFences::prose(['# Title', '~~~', '# In a block', "~~~\r", "after\r", '', '~~~ php', 'never closed']);

        $this->assertEquals(new Prose([1 => '# Title', 5 => 'after', 6 => ''], true), $prose);
        $this->assertEquals(new Prose([1 => 'text'], false), MarkdownFences::prose(['text', '~~~~', '~~~', '~~~~ info', '~~~~~ ']));
    }

    #[Test]
    public function aFenceIsReadWithoutTheLineEndOfWindowsAndOnlyAtTheStartOfALine(): void
    {
        $this->assertEquals([new FencedBlock('php', 2, 2, ["echo 1;\r"])], MarkdownFences::blocks(["~~~php\r", "echo 1;\r", "~~~\r"]));
        $this->assertEquals(new Prose([1 => 'text ~~~', 2 => '-   ~~~'], false), MarkdownFences::prose(['text ~~~', '-   ~~~']));
    }

    #[Test]
    public function theLanguageIsTheFirstWordOfTheInfoStringInLowerCase(): void
    {
        $this->assertSame('php', MarkdownFences::language('PHP title="example.php"'));
        $this->assertSame('php', MarkdownFences::language(' php'));
        $this->assertSame('', MarkdownFences::language(''));
    }
}
