<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Command\EvidenceCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * `kcode evidence` with a stand-in in place of Python 3: it records how each bundled script was started and
 * runs none of them.
 */
#[CoversClass(EvidenceCommand::class)]
final class EvidenceCommandTest extends KcodeTestCase
{
    private const array SELF_TESTS = [
        'test-mutation-inventory.py',
        'test-mutation-inventory-artifact.py',
        'test-mutation-execution-audit.py',
        'test-phpunit-duration-profile.py',
        'test-mutation-test-correlation.py',
        'test-validate-mutation-evidence.py',
        'test-mutation-test-hotspots.py',
        'test-mutation-baseline-regression.py',
        'test-mutation-review-queue.py',
        'test-verify-mutation-manifest.py',
        'test-mutation-skip-audit.py',
        'test-coverage-overlap-contracts.py',
        'test-mutation-orchestrator.py',
        'test-mutation-runtime-profile.py',
    ];

    /** Directory of the stand-in, its log and the temporary directory of a run. */
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = \dirname($this->projectRoot) . '/evidence';
        foreach (['bin', 'tmp'] as $name) {
            mkdir($this->directory . '/' . $name, 0o700, true);
        }
    }

    #[Test]
    public function helpAndUnknownOperationsDoNotProvisionTools(): void
    {
        $help = $this->kcode(['evidence', '--help']);
        $this->assertSame(0, $help['exitCode']);
        $this->assertStringContainsString('inventory', $help['stdout']);
        $this->assertStringContainsString('self-test', $help['stdout']);
        $this->assertSame(2, $this->kcode(['evidence', '../../untrusted.py'])['exitCode']);
        $this->assertSame(2, $this->kcode(['evidence', 'self-test', 'unexpected'])['exitCode']);
        $this->assertSame('', $this->composerCalls());
    }

    #[Test]
    public function dockerModeRequiresAnExplicitHostChoice(): void
    {
        $result = $this->kcode(['evidence', 'self-test', '--docker']);
        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('--no-docker', $result['stderr']);
        $this->assertSame('', $this->dockerCalls());
    }

    #[Test]
    public function isListedWithItsDescription(): void
    {
        $catalog = json_decode($this->kcode(['--help', '--json'])['stdout'], true, 64, JSON_THROW_ON_ERROR);
        $this->assertIsArray($catalog);
        $this->assertIsArray($catalog['commands']);

        $this->assertSame(
            'Analyze mutation and coverage evidence (optional Python 3, host mode)',
            array_column($catalog['commands'], 'description', 'name')['evidence'] ?? null,
        );
    }

    #[Test]
    public function listsItsOperationsWhenItIsGivenNone(): void
    {
        $result = $this->kcode(['evidence'], null, $this->python());

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame(
            "Usage: kcode evidence <operation> [arguments...]\n"
            . 'Operations: inventory, execution-audit, duration-profile, correlation, validate, hotspots, baseline-regression, '
            . "review-queue, verify-manifest, skip-audit, coverage-overlap, mutation-orchestrator, self-test, architecture-policy-check\n",
            $result['stdout'],
        );
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function runsTheScriptOfAnOperationFromAWorkspaceAndRemovesIt(): void
    {
        $result = $this->kcode(['evidence', 'inventory', '--input=infection.json', '--help'], null, $this->python());

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $started = $this->started();
        $this->assertCount(1, $started);
        // Every bundled script is in the workspace when the first one starts, and the arguments follow the script.
        $this->assertMatchesRegularExpression(
            '~\A27 -B ' . preg_quote($this->directory, '~') . '/tmp/kcode-evidence-[0-9a-f]{32}/mutation-inventory\.py --input=infection\.json --help\z~',
            $started[0],
        );
        $this->assertSame([], $this->leftInTemporaryDirectory());
    }

    #[Test]
    public function runsEveryBundledTestInOrderAndStopsAtTheFirstThatFails(): void
    {
        $passed = $this->kcode(['evidence', 'self-test'], null, $this->python());

        $this->assertSame(0, $passed['exitCode'], $passed['stdout'] . $passed['stderr']);
        $this->assertSame(self::SELF_TESTS, $this->scripts());

        unlink($this->directory . '/log');
        $failed = $this->kcode(['evidence', 'self-test'], null, $this->python('test-mutation-execution-audit.py', 3));

        $this->assertSame(3, $failed['exitCode'], $failed['stdout'] . $failed['stderr']);
        $this->assertSame(\array_slice(self::SELF_TESTS, 0, 3), $this->scripts());
        $this->assertSame([], $this->leftInTemporaryDirectory());
    }

    #[Test]
    public function startsNoScriptWithoutAWorkspace(): void
    {
        $environment = [...$this->python(), 'TMPDIR' => $this->directory . '/missing'];
        $result = $this->kcode(['evidence', 'inventory'], null, $environment);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('Cannot allocate evidence workspace.', $result['stderr']);
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function startsNoScriptWhenABundledOneCannotBeRead(): void
    {
        $result = $this->kcode(['evidence', 'inventory'], null, [...$this->python(), ...$this->withUnreadable(\dirname(__DIR__, 2) . '/resources')]);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('Missing evidence resource: mutation-inventory.py', $result['stderr']);
        $this->assertSame([], $this->started());
        // The workspace is removed all the same.
        $this->assertSame([], $this->leftInTemporaryDirectory());
    }

    /**
     * A stand-in for Python 3, first on the PATH of a run. It logs how many files the directory of the script
     * holds and its arguments, and ends with the given status for the named script, 0 for the others.
     *
     * @return array<string, string> The environment of a run that starts it
     */
    private function python(string $failing = '', int $exitCode = 0): array
    {
        $path = $this->directory . '/bin/python3';
        file_put_contents($path, \sprintf(
            "#!/bin/sh\ncount=0\nfor file in \"\${2%%/*}\"/*; do count=\$((count + 1)); done\n"
            . "printf '%%s %%s\\n' \"\$count\" \"\$*\" >> %s\ncase \"\$2\" in */%s) exit %d ;; esac\nexit 0\n",
            escapeshellarg($this->directory . '/log'),
            '' === $failing ? 'none' : $failing,
            $exitCode,
        ));
        chmod($path, 0o755);

        return ['PATH' => $this->directory . '/bin' . PATH_SEPARATOR . getenv('PATH'), 'TMPDIR' => $this->directory . '/tmp'];
    }

    /** @return list<string> One line for each start of the stand-in, in order */
    private function started(): array
    {
        $log = $this->directory . '/log';

        return is_file($log) ? explode("\n", rtrim((string) file_get_contents($log), "\n")) : [];
    }

    /** @return list<string> The script of each start, in order */
    private function scripts(): array
    {
        return array_map(static fn(string $line): string => basename(explode(' ', $line)[2] ?? ''), $this->started());
    }

    /** @return list<string> */
    private function leftInTemporaryDirectory(): array
    {
        return array_values(array_diff((array) scandir($this->directory . '/tmp'), ['.', '..']));
    }
}
