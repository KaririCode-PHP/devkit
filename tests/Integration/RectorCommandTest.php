<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\RectorCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * `kcode rector` previews the changes of Rector with the generated configuration; `--fix` (or `--apply`)
 * applies them. The stand-in Rector prints the arguments it receives; the JSON report is checked by
 * JsonOutputTest.
 */
#[CoversClass(RectorCommand::class)]
final class RectorCommandTest extends KcodeTestCase
{
    #[Test]
    public function printsItsUsageAndDescription(): void
    {
        $this->assertSame(
            "Usage: kcode rector [--fix] [--json] [Rector options...]\n\nRun Rector (--fix to apply changes)\n",
            $this->kcode(['rector', '--help'])['stdout'],
        );
    }

    #[Test]
    public function previewsTheChangesByDefault(): void
    {
        $result = $this->kcode(['rector']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $output = $this->plain($result['stdout']);
        $this->assertStringContainsString("  KaririCode Devkit — Rector (previewing)\n", $output);
        $this->assertStringContainsString("rector process --config {$this->projectRoot}/.kcode/rector.php --dry-run --no-ansi\n", $output);
        $this->assertMatchesRegularExpression('/^✓ Rector clean \(\d+\.\d{2}s\)$/m', $output);
    }

    #[Test]
    public function appliesTheChangesWhenAskedTo(): void
    {
        foreach (['--fix', '--apply'] as $flag) {
            $result = $this->kcode(['rector', $flag, 'src']);

            $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
            $output = $this->plain($result['stdout']);
            $this->assertStringContainsString("  KaririCode Devkit — Rector (applying)\n", $output, $flag);
            $this->assertStringContainsString("rector process --config {$this->projectRoot}/.kcode/rector.php --no-ansi src\n", $output, $flag);
            $this->assertMatchesRegularExpression('/^✓ Rector applied \(\d+\.\d{2}s\)$/m', $output, $flag);
        }
    }

    #[Test]
    public function exitsWithTheExitCodeOfRectorWhenItFindsChanges(): void
    {
        $this->assertSame(0, $this->kcode(['init'])['exitCode']);
        $this->stub('rector', "echo '1 file would have been changed (dry-run) by Rector'\nexit 1");

        $result = $this->kcode(['rector']);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString("1 file would have been changed (dry-run) by Rector\n", $this->plain($result['stdout']));
        $this->assertMatchesRegularExpression('/^✗ Rector found issues \(\d+\.\d{2}s\)$/m', $this->plain($result['stderr']));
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
