<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\TerminalOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TerminalOutput::class)]
final class TerminalOutputTest extends TestCase
{
    #[Test]
    public function removesTheControlSequencesOfATerminal(): void
    {
        $this->assertSame('Tests: 3, Failures: 1', TerminalOutput::plain("\033[30;42mTests: 3\033[0m, \033[2KFailures: 1\033[?25h"));
        $this->assertSame('plain text', TerminalOutput::plain('plain text'));
    }
}
