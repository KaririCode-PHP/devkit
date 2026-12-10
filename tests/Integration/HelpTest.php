<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use FilesystemIterator;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Command\AbstractCommand;
use KaririCode\Devkit\Command\Application;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * `kcode <command> --help` prints the usage line and the description of the command and runs nothing: it
 * installs no toolchain, starts no container and writes no file. A command that hands its arguments to
 * another program (`run`, `exec`, `evidence`) takes only a `--help` right after its name as its own.
 */
#[CoversClass(Application::class)]
#[CoversClass(AbstractCommand::class)]
final class HelpTest extends KcodeTestCase
{
    #[Test]
    public function everyListedCommandAnswersHelpWithoutRunning(): void
    {
        $catalog = json_decode($this->kcode(['--help', '--json'])['stdout'], true, 64, JSON_THROW_ON_ERROR);
        $this->assertIsArray($catalog);
        $this->assertIsArray($catalog['commands']);
        $before = $this->files();

        foreach ($catalog['commands'] as $command) {
            $this->assertIsArray($command);
            $this->assertIsString($command['name']);
            $result = $this->kcode([$command['name'], '--help']);

            $this->assertSame(0, $result['exitCode'], $command['name'] . ': ' . $result['stderr']);
            $this->assertSame('', $result['stderr'], $command['name']);
            // A few synopses name the global option they accept before the command, as in `kcode [--no-docker] security:sca`.
            $this->assertMatchesRegularExpression('/^Usage: kcode (\[[^\]]+\] )?' . preg_quote($command['name'], '/') . '(\s|$)/', $result['stdout']);
        }

        $this->assertSame('', $this->composerCalls());
        $this->assertSame('', $this->dockerCalls());
        $this->assertSame($before, $this->files());
    }

    #[Test]
    public function printsTheUsageLineAndTheDescription(): void
    {
        $this->assertSame(
            "Usage: kcode clean [--all]\n\nRemove .kcode/build/ (--all removes the whole .kcode/)\n",
            $this->kcode(['clean', '--help'])['stdout'],
        );
        $this->assertSame(
            "Usage: kcode sbom [<output>]\n\nGenerate CycloneDX 1.5 from Composer locks [output]\n",
            $this->kcode(['sbom', '--help'])['stdout'],
        );
    }

    #[Test]
    public function aShortFlagOrOneAfterOtherArgumentsAlsoAsksForHelp(): void
    {
        mkdir($this->projectRoot . '/.kcode/build', 0o777, true);
        $help = $this->kcode(['clean', '--help'])['stdout'];

        $this->assertSame($help, $this->kcode(['clean', '-h'])['stdout']);
        $this->assertSame($help, $this->kcode(['clean', '--all', '--help'])['stdout']);
        $this->assertDirectoryExists($this->projectRoot . '/.kcode/build');
    }

    #[Test]
    public function aHelpFlagAfterTheEndOfOptionsBelongsToTheCommand(): void
    {
        $result = $this->kcode(['test', '--', '--help']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringNotContainsString('Usage: kcode test', $result['stdout']);
        $this->assertStringContainsString('phpunit', $result['stdout']);
        $this->assertStringContainsString('-- --help', $result['stdout']);
    }

    #[Test]
    public function aCommandThatForwardsItsArgumentsHandsALaterHelpOn(): void
    {
        $result = $this->kcode(['run', 'infection', '--help']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('infection --help', $result['stdout']);
        $this->assertStringNotContainsString('Usage: kcode run', $result['stdout']);

        $this->markContainerRunning();
        $exec = $this->kcode(['exec', 'php', '--help']);

        $this->assertSame(0, $exec['exitCode'], $exec['stderr']);
        $this->assertStringContainsString($this->execOptions() . ' php --help', $this->dockerCalls());
        $this->assertStringNotContainsString('Usage: kcode exec', $exec['stdout']);
    }

    /** @return list<string> The paths under the project, relative to it and sorted */
    private function files(): array
    {
        $files = [];
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->projectRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($items as $item) {
            $this->assertInstanceOf(SplFileInfo::class, $item);
            $files[] = substr($item->getPathname(), \strlen($this->projectRoot) + 1);
        }
        sort($files);

        return $files;
    }
}
