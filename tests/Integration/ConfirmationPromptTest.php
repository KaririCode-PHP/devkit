<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\AbstractCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * How a command reads the answer to a yes/no question on standard input, through the question `kcode migrate`
 * asks before it removes Docker scaffolding. `y`, `yes`, `s` and `sim` approve, in any case and with spaces
 * around them; an empty answer, or no input at all, takes the default of the question, which is no here.
 */
#[CoversClass(AbstractCommand::class)]
final class ConfirmationPromptTest extends KcodeTestCase
{
    private const string QUESTION = '? Remove the Docker scaffolding? (kcode up replaces it) [y/N] ';

    /** @return iterable<string, array{string}> */
    public static function emptyAnswers(): iterable
    {
        yield 'Enter' => ["\n"];
        yield 'no input' => [''];
    }

    /** @return iterable<string, array{string}> */
    public static function approvals(): iterable
    {
        yield 'y' => ["y\n"];
        yield 'yes in capitals, with spaces' => [" YES \n"];
        yield 's' => ["s\n"];
        yield 'sim' => ["sim\n"];
    }

    #[Test]
    #[DataProvider('emptyAnswers')]
    public function anEmptyAnswerTakesTheDefault(string $input): void
    {
        $this->assertStringContainsString(self::QUESTION . "⚠ Kept the Docker scaffolding.\n", $this->migrate($input));
        $this->assertFileExists($this->projectRoot . '/docker-compose.yml');
    }

    #[Test]
    #[DataProvider('approvals')]
    public function aYesInEnglishOrPortugueseApproves(string $input): void
    {
        $this->assertStringContainsString(self::QUESTION . "✓ Removed 1 Docker file(s)/directory(ies).\n", $this->migrate($input));
        $this->assertFileDoesNotExist($this->projectRoot . '/docker-compose.yml');
    }

    #[Test]
    public function anyOtherAnswerDeclines(): void
    {
        $this->assertStringContainsString(self::QUESTION . "⚠ Kept the Docker scaffolding.\n", $this->migrate("yep\n"));
        $this->assertFileExists($this->projectRoot . '/docker-compose.yml');
    }

    /** Run `kcode migrate` on a project with Docker scaffolding, and return what it printed, without colors. */
    private function migrate(string $input): string
    {
        touch($this->projectRoot . '/docker-compose.yml');

        $result = $this->kcode(['migrate'], input: $input);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

        return (string) preg_replace('/\e\[[0-9;]*m/', '', $result['stdout']);
    }
}
