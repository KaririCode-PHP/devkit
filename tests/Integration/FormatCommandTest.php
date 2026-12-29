<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\FormatCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * `kcode format` applies the code style with PHP-CS-Fixer, then the changes of Rector, hands its arguments to
 * both, and exits with the highest exit code of the two. The tools are the stand-ins the fake Composer
 * installs, which print the arguments they receive.
 */
#[CoversClass(FormatCommand::class)]
final class FormatCommandTest extends KcodeTestCase
{
    #[Test]
    public function printsItsUsageAndDescription(): void
    {
        $this->assertSame(
            "Usage: kcode format [options for PHP-CS-Fixer and Rector...]\n\nApply all formatting (cs:fix + rector --fix)\n",
            $this->kcode(['format', '--help'])['stdout'],
        );
    }

    #[Test]
    public function fixesTheCodeStyleThenAppliesRector(): void
    {
        $result = $this->kcode(['format', 'src']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $output = $this->plain($result['stdout']);
        // The command needs the toolchain, so kcode installs it before the command runs.
        $this->assertStringContainsString('Installing the toolchain into .kcode/vendor/', $output);
        $this->assertMatchesRegularExpression(
            '/  KaririCode Devkit — Format\n─+\n'
            . '▸ Running php-cs-fixer fix…\n'
            . preg_quote("php-cs-fixer fix --config {$this->projectRoot}/.kcode/php-cs-fixer.php --diff --no-ansi src", '/') . '\n'
            . '✓ CS-Fixer done \(\d+\.\d{2}s\)\n\n'
            . '▸ Running rector process…\n'
            . preg_quote("rector process --config {$this->projectRoot}/.kcode/rector.php --no-ansi src", '/') . '\n'
            . '✓ Rector done \(\d+\.\d{2}s\)\n$/u',
            $output,
        );
    }

    #[Test]
    public function runsBothToolsAndExitsWithTheHighestExitCode(): void
    {
        $this->assertSame(0, $this->kcode(['init'])['exitCode']);
        $this->stub('php-cs-fixer', "echo php-cs-fixer-failure-canary\nexit 1");
        $this->stub('rector', "echo rector-failure-canary\nexit 2");

        $result = $this->kcode(['format']);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $output = $this->plain($result['stdout']);
        $this->assertStringContainsString("php-cs-fixer-failure-canary\n", $output);
        $this->assertStringContainsString("rector-failure-canary\n", $output);
        $this->assertMatchesRegularExpression('/^✗ CS-Fixer failed \(\d+\.\d{2}s\)\n✗ Rector failed \(\d+\.\d{2}s\)\n$/', $this->plain($result['stderr']));
    }

    #[Test]
    public function keepsTheExitCodeOfPhpCsFixerWhenRectorPasses(): void
    {
        $this->assertSame(0, $this->kcode(['init'])['exitCode']);
        $this->stub('php-cs-fixer', 'exit 8');

        $result = $this->kcode(['format']);

        $this->assertSame(8, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertMatchesRegularExpression('/^✓ Rector done \(\d+\.\d{2}s\)$/m', $this->plain($result['stdout']));
        $this->assertMatchesRegularExpression('/^✗ CS-Fixer failed \(\d+\.\d{2}s\)\n$/', $this->plain($result['stderr']));
    }

    /** Replace the stand-in of a toolchain binary with a shell script body. */
    private function stub(string $tool, string $body): void
    {
        $path = $this->projectRoot . '/.kcode/vendor/bin/' . $tool;
        file_put_contents($path, "#!/bin/sh\n{$body}\n");
        chmod($path, 0o755);
    }

    /** The text of an output without its terminal colors. */
    private function plain(string $output): string
    {
        return (string) preg_replace('/\e\[[0-9;]*m/', '', $output);
    }
}
