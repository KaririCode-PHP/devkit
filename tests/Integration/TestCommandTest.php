<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\TestCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * `kcode test` runs PHPUnit with the generated configuration: `--coverage` writes the HTML report into
 * `.kcode/build/coverage`, `--suite=<name>` selects a test suite, and every other argument reaches PHPUnit.
 * The stand-in PHPUnit prints the arguments it receives; the JSON report is checked by JsonOutputTest.
 */
#[CoversClass(TestCommand::class)]
final class TestCommandTest extends KcodeTestCase
{
    #[Test]
    public function printsItsUsageAndDescription(): void
    {
        $this->assertSame(
            "Usage: kcode test [--coverage] [--suite=<name>] [--json] [PHPUnit options...]\n\nRun PHPUnit tests\n",
            $this->kcode(['test', '--help'])['stdout'],
        );
    }

    #[Test]
    public function writesTheCoverageReportAndRunsTheChosenSuite(): void
    {
        $result = $this->kcode(['test', '--coverage', '--suite=Unit', '--filter=Example']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $output = $this->plain($result['stdout']);
        $this->assertStringContainsString("  KaririCode Devkit — Test\n", $output);
        $this->assertStringContainsString(
            "phpunit --configuration {$this->projectRoot}/.kcode/phpunit.xml.dist --testdox --colors=always"
            . " --coverage-html {$this->projectRoot}/.kcode/build/coverage --testsuite Unit --filter=Example\n",
            $output,
        );
        $this->assertMatchesRegularExpression('/^✓ Tests passed \(\d+\.\d{2}s\)$/m', $output);
    }

    #[Test]
    public function exitsWithTheExitCodeOfAFailedRun(): void
    {
        $this->assertSame(0, $this->kcode(['init'])['exitCode']);
        $this->stub('phpunit', "echo 'Tests: 3, Errors: 1'\nexit 2");

        $result = $this->kcode(['test']);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString("Tests: 3, Errors: 1\n", $this->plain($result['stdout']));
        $this->assertMatchesRegularExpression('/^✗ Tests failed — exit code 2 \(\d+\.\d{2}s\)$/m', $this->plain($result['stderr']));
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
