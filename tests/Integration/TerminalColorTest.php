<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Runner\ComposerAuditRunner;
use KaririCode\Devkit\Runner\CsFixerRunner;
use KaririCode\Devkit\Runner\PhpUnitRunner;
use KaririCode\Devkit\Runner\RectorApplyRunner;
use KaririCode\Devkit\Runner\RectorRunner;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * A tool writes to a pipe of kcode and cannot see the terminal behind it, so kcode asks it for colors when its own
 * output is a terminal. The other tests read kcode through a pipe, where it asks for plain text.
 */
#[CoversClass(ComposerAuditRunner::class)]
#[CoversClass(CsFixerRunner::class)]
#[CoversClass(PhpUnitRunner::class)]
#[CoversClass(RectorApplyRunner::class)]
#[CoversClass(RectorRunner::class)]
final class TerminalColorTest extends KcodeTestCase
{
    /** @param list<string> $arguments */
    #[Test]
    #[TestWith([['test'], ' --testdox --colors=always'])]
    #[TestWith([['cs:fix'], ' --diff --ansi'])]
    #[TestWith([['rector'], ' --dry-run --ansi'])]
    #[TestWith([['rector', '--apply'], '/rector.php --ansi'])]
    public function asksEachToolForColorsOnATerminal(array $arguments, string $option): void
    {
        $result = $this->kcode($arguments, environment: ['NO_COLOR' => ''], isTerminal: true);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString($option, $result['stdout']);
        $this->assertStringContainsString("\x1b[", $result['stdout']);
    }

    #[Test]
    public function asksComposerForColorsOnATerminal(): void
    {
        $result = $this->kcode(['security'], environment: ['NO_COLOR' => ''], isTerminal: true);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame("composer audit --format=plain --ansi\n", $this->composerCalls());
    }

    #[Test]
    public function asksForPlainTextOnATerminalWhenTheUserWantsNoColor(): void
    {
        $result = $this->kcode(['test'], environment: ['NO_COLOR' => '1'], isTerminal: true);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString(' --testdox --colors=never', $result['stdout']);
        $this->assertStringNotContainsString("\x1b[", $result['stdout']);
    }
}
