<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\Application;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * How kcode dispatches a command line: the version, a command it does not know, a toolchain it cannot
 * prepare and a command that fails. Each failure is reported on standard error, with a non-zero exit code.
 */
#[CoversClass(Application::class)]
final class ApplicationTest extends KcodeTestCase
{
    #[Test]
    public function printsTheVersion(): void
    {
        foreach (['--version', '-V'] as $option) {
            $result = $this->kcode([$option]);

            $this->assertSame(0, $result['exitCode'], $option);
            $this->assertSame('', $result['stderr'], $option);
            $this->assertSame('KaririCode Devkit ' . Devkit::version() . "\n", $this->plain($result['stdout']), $option);
        }
    }

    #[Test]
    public function refusesACommandItDoesNotKnow(): void
    {
        $result = $this->kcode(['deploy', '--force']);

        $this->assertSame(1, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertSame(
            "✗ Unknown command: deploy\n  Run kcode --help for available commands.\n",
            $this->plain($result['stderr']),
        );
        $this->assertSame('', $this->composerCalls());
        $this->assertSame('', $this->dockerCalls());
    }

    #[Test]
    public function runsNoToolWhenTheToolchainCannotBePrepared(): void
    {
        $composer = \dirname($this->projectRoot) . '/bin/composer-that-fails';
        file_put_contents($composer, "#!/bin/sh\necho \"composer \$*\" >> \"\$KCODE_FAKE_COMPOSER_LOG\"\nexit 3\n");
        chmod($composer, 0o755);

        $result = $this->kcode(['test'], null, ['COMPOSER_BINARY' => $composer]);

        $this->assertSame(3, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame("✗ Toolchain preparation failed (exit 3).\n", $this->plain($result['stderr']));
        $this->assertStringContainsString('Installing the toolchain into .kcode/vendor/', $result['stdout']);
        $this->assertStringContainsString("install --working-dir={$this->projectRoot}/.kcode ", $this->composerCalls());
        $this->assertStringNotContainsString('KaririCode Devkit — Test', $result['stdout']);
    }

    #[Test]
    public function printsTheReasonACommandFailedAndExitsWithOne(): void
    {
        file_put_contents($this->projectRoot . '/composer.json', '{');

        $result = $this->kcode(['test']);

        $this->assertSame(1, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertSame(
            "✗ The composer.json in \"{$this->projectRoot}\" is not valid JSON. Fix the file and run again.\n",
            $this->plain($result['stderr']),
        );
        $this->assertSame('', $this->composerCalls());
        $this->assertDirectoryDoesNotExist($this->projectRoot . '/.kcode');
    }

    #[Test]
    public function humanReadableOutputHasNoColorWhenPiped(): void
    {
        foreach (['', '1', '0'] as $noColor) {
            $environment = ['NO_COLOR' => $noColor];
            foreach ([['--version'], ['--help'], ['not-a-command'], ['test']] as $arguments) {
                $result = $this->kcode($arguments, null, $environment);
                $this->assertStringNotContainsString("\x1b[", $result['stdout']);
                $this->assertStringNotContainsString("\x1b[", $result['stderr']);
            }
            $invalid = $this->kcode(['--version'], null, ['KCODE_DOCKER' => 'invalid', ...$environment]);
            $this->assertSame(2, $invalid['exitCode']);
            $this->assertStringNotContainsString("\x1b[", $invalid['stderr']);
        }
    }

    /** The text of an output without its terminal colors. */
    private function plain(string $output): string
    {
        return (string) preg_replace('/\e\[[0-9;]*m/', '', $output);
    }
}
