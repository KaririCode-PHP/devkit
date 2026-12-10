<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\AnalyseCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * `kcode analyse` runs PHPStan, then Psalm, skips an analyser that is not installed and exits with the
 * highest exit code of those that ran. The analysers are the stand-ins the fake Composer installs; the JSON
 * report is checked by JsonOutputTest.
 */
#[CoversClass(AnalyseCommand::class)]
final class AnalyseCommandTest extends KcodeTestCase
{
    #[Test]
    public function printsItsUsageAndDescription(): void
    {
        $this->assertSame(
            "Usage: kcode analyse [--json]\n\nRun static analysis (PHPStan + Psalm)\n",
            $this->kcode(['analyse', '--help'])['stdout'],
        );
    }

    #[Test]
    public function skipsAnAnalyserThatIsNotInstalled(): void
    {
        $this->assertSame(0, $this->kcode(['init'])['exitCode']);
        unlink($this->projectRoot . '/.kcode/vendor/bin/psalm');

        $result = $this->kcode(['analyse']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $output = $this->plain($result['stdout']);
        $this->assertMatchesRegularExpression('/^✓ phpstan passed \(\d+\.\d{2}s\)$/m', $output);
        $this->assertStringContainsString("⚠ psalm not available — skipping\n", $output);
        $this->assertStringNotContainsString('Running psalm', $output);
    }

    #[Test]
    public function exitsWithTheHighestExitCodeOfTheAnalysersThatFailed(): void
    {
        $this->assertSame(0, $this->kcode(['init'])['exitCode']);
        $this->stub('phpstan', "echo phpstan-failure-canary\nexit 2");
        $this->stub('psalm', "echo psalm-failure-canary\nexit 1");

        $result = $this->kcode(['analyse']);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $output = $this->plain($result['stdout']);
        $errors = $this->plain($result['stderr']);
        $this->assertStringContainsString("phpstan-failure-canary\n", $output);
        $this->assertStringContainsString("psalm-failure-canary\n", $output);
        $this->assertMatchesRegularExpression('/^✗ phpstan failed — exit code 2 \(\d+\.\d{2}s\)\n✗ psalm failed — exit code 1 \(\d+\.\d{2}s\)\n$/', $errors);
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
