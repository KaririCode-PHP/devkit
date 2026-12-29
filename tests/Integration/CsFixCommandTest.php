<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\CsFixCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * `kcode cs:fix` fixes the code style with the generated PHP-CS-Fixer configuration; `--check` (or
 * `--dry-run`) only reports. The stand-in PHP-CS-Fixer prints the arguments it receives; the JSON report is
 * checked by JsonOutputTest.
 */
#[CoversClass(CsFixCommand::class)]
final class CsFixCommandTest extends KcodeTestCase
{
    #[Test]
    public function printsItsUsageAndDescription(): void
    {
        $this->assertSame(
            "Usage: kcode cs:fix [--check] [--json] [PHP-CS-Fixer options...]\n\nFix code style (--check for dry-run)\n",
            $this->kcode(['cs:fix', '--help'])['stdout'],
        );
    }

    #[Test]
    public function fixesTheCodeStyleUnlessOnlyAskedToCheckIt(): void
    {
        $fixing = $this->kcode(['cs:fix', 'src']);

        $this->assertSame(0, $fixing['exitCode'], $fixing['stdout'] . $fixing['stderr']);
        $output = $this->plain($fixing['stdout']);
        $this->assertStringContainsString("  KaririCode Devkit — CS fixing\n", $output);
        $this->assertStringContainsString("php-cs-fixer fix --config {$this->projectRoot}/.kcode/php-cs-fixer.php --diff --no-ansi src\n", $output);
        $this->assertMatchesRegularExpression('/^✓ Code style fixed \(\d+\.\d{2}s\)$/m', $output);

        foreach (['--check', '--dry-run'] as $flag) {
            $checking = $this->kcode(['cs:fix', $flag]);

            $this->assertSame(0, $checking['exitCode'], $checking['stdout'] . $checking['stderr']);
            $output = $this->plain($checking['stdout']);
            $this->assertStringContainsString("  KaririCode Devkit — CS checking\n", $output, $flag);
            $this->assertStringContainsString("php-cs-fixer fix --config {$this->projectRoot}/.kcode/php-cs-fixer.php --diff --no-ansi --dry-run\n", $output, $flag);
            $this->assertMatchesRegularExpression('/^✓ Code style OK \(\d+\.\d{2}s\)$/m', $output, $flag);
        }
    }

    #[Test]
    public function exitsWithTheExitCodeOfPhpCsFixerWhenItFindsIssues(): void
    {
        $this->assertSame(0, $this->kcode(['init'])['exitCode']);
        $this->stub('php-cs-fixer', "echo '1) src/Example.php'\nexit 8");

        $result = $this->kcode(['cs:fix', '--check']);

        $this->assertSame(8, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString("1) src/Example.php\n", $this->plain($result['stdout']));
        $this->assertMatchesRegularExpression('/^✗ Code style issues found \(\d+\.\d{2}s\)$/m', $this->plain($result['stderr']));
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
