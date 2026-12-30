<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\SecurityCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * `kcode security` runs `composer audit` with the arguments it is given and exits with its exit code. Each run
 * points COMPOSER_BINARY and PATH at the same stand-in, so no audit reaches the network, whichever of the two
 * the command reads. It needs no toolchain, but in `--docker` mode it runs the audit inside the PHP container.
 */
#[CoversClass(SecurityCommand::class)]
final class SecurityCommandTest extends KcodeTestCase
{
    #[Test]
    public function printsItsUsageAndDescription(): void
    {
        $this->assertSame(
            "Usage: kcode security [--json] [composer audit options...]\n\nRun composer audit for security vulnerabilities\n",
            $this->kcode(['security', '--help'])['stdout'],
        );
    }

    #[Test]
    public function wrapsComposerInOneJsonDocument(): void
    {
        $result = $this->audit(\dirname($this->projectRoot) . '/bin', ['--json', '--locked']);
        $this->assertSame(0, $result['exitCode']);
        $this->assertSame('security', json_decode($result['stdout'], true, 32, \JSON_THROW_ON_ERROR)['command']);
        $this->assertSame("composer audit --format=plain --no-ansi --locked\n", $this->composerCalls());
    }

    #[Test]
    public function distinguishesAuditFindingsFromTransportFailureInJson(): void
    {
        $directory = \dirname($this->projectRoot) . '/audit';
        mkdir($directory);
        foreach ([1 => 1, 2 => 1, 3 => 1, 100 => 2] as $exit => $expected) {
            file_put_contents($directory . '/composer', "#!/bin/sh\nexit {$exit}\n");
            chmod($directory . '/composer', 0o755);
            $result = $this->audit($directory, ['--json']);
            $this->assertSame($expected, $result['exitCode']);
            $this->assertSame($expected, json_decode($result['stdout'], true, 32, \JSON_THROW_ON_ERROR)['exit_code']);
        }
    }

    #[Test]
    public function passesWhenComposerAuditFindsNothing(): void
    {
        $result = $this->audit(\dirname($this->projectRoot) . '/bin', ['--locked']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertSame("composer audit --format=plain --no-ansi --locked\n", $this->composerCalls());
        $output = $this->plain($result['stdout']);
        $this->assertStringContainsString("  KaririCode Devkit — Security Audit\n", $output);
        $this->assertMatchesRegularExpression('/^✓ Composer audit passed under its configured policy \(\d+\.\d{2}s\)$/m', $output);
        $this->assertDirectoryDoesNotExist($this->projectRoot . '/.kcode', 'The audit needs no toolchain.');
    }

    #[Test]
    public function exitsWithTheExitCodeOfAnAuditThatDidNotPass(): void
    {
        $directory = \dirname($this->projectRoot) . '/audit';
        mkdir($directory);
        file_put_contents($directory . '/composer', "#!/bin/sh\necho 'Found 1 security vulnerability advisory affecting 1 package'\nexit 1\n");
        chmod($directory . '/composer', 0o755);

        $result = $this->audit($directory);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString("Found 1 security vulnerability advisory affecting 1 package\n", $this->plain($result['stdout']));
        $this->assertMatchesRegularExpression(
            '/^✗ Audit did not pass \(findings or operational failure; \d+\.\d{2}s\)\n$/',
            $this->plain($result['stderr']),
        );
    }

    #[Test]
    public function runsTheComposerThatComposerBinaryNames(): void
    {
        $directory = \dirname($this->projectRoot) . '/audit';
        mkdir($directory);
        file_put_contents($directory . '/composer', "#!/bin/sh\necho 'Found 1 security vulnerability advisory affecting 1 package'\nexit 1\n");
        chmod($directory . '/composer', 0o755);

        // The Composer first on PATH passes; the one COMPOSER_BINARY names does not.
        $result = $this->kcode(['security'], null, [
            'COMPOSER_BINARY' => $directory . '/composer',
            'PATH' => \dirname($this->projectRoot) . '/bin:' . getenv('PATH'),
        ]);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString("Found 1 security vulnerability advisory affecting 1 package\n", $this->plain($result['stdout']));
        $this->assertSame('', $this->composerCalls());
    }

    #[Test]
    public function auditsInsideTheContainerInDockerMode(): void
    {
        $result = $this->audit(\dirname($this->projectRoot) . '/bin', ['--docker']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $this->composerCalls(), 'Host composer must not run in Docker mode.');
        $this->assertStringContainsString('up --detach --wait', $this->dockerCalls());
        $this->assertStringContainsString($this->execOptions() . ' composer audit --format=plain --no-ansi', $this->dockerCalls());
    }

    /**
     * Run `kcode security` with the Composer of a directory as COMPOSER_BINARY and first on PATH.
     *
     * @param list<string> $arguments
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function audit(string $composerDirectory, array $arguments = []): array
    {
        return $this->kcode(['security', ...$arguments], null, [
            'COMPOSER_BINARY' => $composerDirectory . '/composer',
            'PATH' => $composerDirectory . ':' . getenv('PATH'),
        ]);
    }

    /** The text of an output without its terminal colors. */
    private function plain(string $output): string
    {
        return (string) preg_replace('/\e\[[0-9;]*m/', '', $output);
    }
}
