<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use FilesystemIterator;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\ProcessExecutor;
use Override;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Reusable evidence analysis for Infection and PHPUnit artifacts.
 * Python 3 is optional and required only by this explicit host-mode command.
 */
final class EvidenceCommand extends AbstractCommand
{
    private const array TOOLS = [
        'inventory' => 'mutation-inventory.py',
        'execution-audit' => 'mutation-execution-audit.py',
        'duration-profile' => 'phpunit-duration-profile.py',
        'correlation' => 'mutation-test-correlation.py',
        'validate' => 'validate-mutation-evidence.py',
        'hotspots' => 'mutation-test-hotspots.py',
        'baseline-regression' => 'mutation-baseline-regression.py',
        'review-queue' => 'mutation-review-queue.py',
        'verify-manifest' => 'verify-mutation-manifest.py',
        'skip-audit' => 'mutation-skip-audit.py',
        'coverage-overlap' => 'coverage-overlap.py',
        'mutation-orchestrator' => 'mutation-orchestrator.py',
    ];

    private const array SUPPORT = ['mutation_runtime_profile.py'];

    private const array TESTS = [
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

    #[Override]
    public function name(): string
    {
        return 'evidence';
    }

    #[Override]
    public function description(): string
    {
        return 'Analyze mutation and coverage evidence (optional Python 3, host mode)';
    }

    #[Override]
    public function help(): void
    {
        $this->line('Usage: kcode evidence <operation> [arguments...]');
        $this->line('Operations: ' . implode(', ', [...array_keys(self::TOOLS), 'self-test']));
    }

    /** The arguments after the operation go to its Python script, `--help` included. */
    #[Override]
    public function forwardsArguments(): bool
    {
        return true;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $operation = array_shift($arguments);
        if (null === $operation) {
            $this->help();

            return 0;
        }

        if ('self-test' !== $operation && ! isset(self::TOOLS[$operation])) {
            $this->error('Unknown evidence operation.');

            return 2;
        }

        if ('self-test' === $operation && [] !== $arguments) {
            $this->error('The evidence self-test does not accept arguments.');

            return 2;
        }

        $executor = $devkit->executor();
        if ($executor->isContainerized()) {
            $this->error('Evidence tools require host Python 3. Use --no-docker explicitly.');

            return 2;
        }

        $directory = sys_get_temp_dir() . '/kcode-evidence-' . bin2hex(random_bytes(16));
        if (! mkdir($directory, 0o700)) {
            throw new RuntimeException('Cannot allocate evidence workspace.');
        }

        try {
            $this->materialize($directory);
            $scripts = 'self-test' === $operation ? self::TESTS : [self::TOOLS[$operation]];

            return $this->runScripts($executor, $directory, $scripts, $arguments);
        } finally {
            $this->removeWorkspace($directory);
        }
    }

    /**
     * Run the scripts in the workspace in order, and stop at the first that fails.
     *
     * @param list<string> $scripts
     * @param list<string> $arguments
     */
    private function runScripts(ProcessExecutor $executor, string $directory, array $scripts, array $arguments): int
    {
        foreach ($scripts as $script) {
            $code = $executor->passthru(['python3', '-B', $directory . '/' . $script, ...$arguments], inContainer: false);
            if (0 !== $code) {
                return $code;
            }
        }

        return 0;
    }

    private function materialize(string $directory): void
    {
        $resources = \dirname(__DIR__, 2) . '/resources/evidence/';
        foreach ([...array_values(self::TOOLS), ...self::SUPPORT, ...self::TESTS] as $script) {
            if (! copy($resources . $script, $directory . '/' . $script)) {
                throw new RuntimeException('Missing evidence resource: ' . $script);
            }
        }
    }

    private function removeWorkspace(string $directory): void
    {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            /** @var SplFileInfo $item */
            $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($directory);
    }
}
