<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\QualityCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * The report `kcode quality` prints for people: one line per tool in the order of the pipeline, the output
 * of a tool only when it fails, and a summary that names the failed tools. The JSON report is checked by
 * JsonOutputTest; the tools are the stand-ins the fake Composer installs.
 */
#[CoversClass(QualityCommand::class)]
final class QualityCommandTest extends KcodeTestCase
{
    #[Test]
    public function printsItsUsageAndDescription(): void
    {
        $this->assertSame(
            "Usage: kcode quality [--json]\n\nFull pipeline: cs:check → analyse → config:providers → test\n",
            $this->kcode(['quality', '--help'])['stdout'],
        );
    }

    #[Test]
    public function reportsEveryToolThatPassedAndTheTotal(): void
    {
        $result = $this->kcode(['quality']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $output = $this->plain($result['stdout']);
        $this->assertStringContainsString("  KaririCode Devkit — Quality Pipeline\n", $output);
        $this->assertSame(['cs-fixer', 'phpstan', 'psalm', 'phpunit'], $this->passedTools($output));
        $this->assertMatchesRegularExpression('/^✓ All 4 tool\(s\) passed \(\d+\.\d{2}s total\)$/m', $output);
        // The output of a tool that passed is left out.
        $this->assertStringNotContainsString('php-cs-fixer fix', $output);
    }

    #[Test]
    public function printsTheOutputOfTheFailedToolsAndNamesThemInTheSummary(): void
    {
        $this->assertSame(0, $this->kcode(['init'])['exitCode']);
        $this->stub('phpstan', "echo phpstan-failure-canary\nexit 1");
        $this->stub('phpunit', "echo phpunit-failure-canary\nexit 2");

        $result = $this->kcode(['quality']);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $output = $this->plain($result['stdout']);
        $errors = $this->plain($result['stderr']);
        $this->assertSame(['cs-fixer', 'psalm'], $this->passedTools($output));
        $this->assertStringContainsString("phpstan-failure-canary\n", $output);
        $this->assertStringContainsString("phpunit-failure-canary\n", $output);
        $this->assertMatchesRegularExpression('/^✗ phpstan failed — exit code 1 \(\d+\.\d{2}s\)$/m', $errors);
        $this->assertMatchesRegularExpression('/^✗ phpunit failed — exit code 2 \(\d+\.\d{2}s\)$/m', $errors);
        $this->assertMatchesRegularExpression('/^✗ 2 of 4 tool\(s\) failed \(\d+\.\d{2}s total\)$/m', $errors);
        $this->assertStringEndsWith("✗   └─ phpstan (exit 1)\n✗   └─ phpunit (exit 2)\n", $errors);
    }

    /**
     * The tools a report line says passed, in the order of the report.
     *
     * @return list<string>
     */
    private function passedTools(string $output): array
    {
        preg_match_all('/^✓ (\S+) passed \(\d+\.\d{2}s\)$/m', $output, $matches);

        return $matches[1];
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
