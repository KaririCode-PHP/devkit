<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationExampleRun;
use Override;

use const PHP_BINARY;

/**
 * `kcode docs:examples:run`: the PHP examples of the README, of docs/ (decision records excepted) and of the
 * docblocks of src/, each run in a fresh process, as the KaririCode Specification (§17.3) asks. Unlike the
 * other `docs:*` commands it runs the project's code, as `kcode test` does, inside the project container in
 * Docker mode. The result is passed (exit 0), failed (exit 1) or incomplete (exit 2): an example that
 * cannot run because the project has no autoloader, or because PHP cannot start, never passes.
 *
 * @internal
 *
 * @phpstan-import-type Outcome from DocumentationExampleRun
 * @phpstan-import-type Report from DocumentationExampleRun
 */
final class DocumentationExamplesRunCommand extends AbstractCommand
{
    private const array EXIT = ['passed' => 0, 'failed' => 1, 'incomplete' => 2];

    private const array MARKS = [
        'passed' => "\033[32m✓\033[0m",
        'failed' => "\033[31m✗\033[0m",
        'timeout' => "\033[31m✗\033[0m",
        'incomplete' => "\033[33m?\033[0m",
        'skipped' => "\033[2m-\033[0m",
    ];

    #[Override]
    public function name(): string
    {
        return 'docs:examples:run';
    }

    #[Override]
    public function description(): string
    {
        return 'Run the PHP examples of the README, docs/ and docblocks, each in a fresh process (runs the project code)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode docs:examples:run [--timeout=<seconds>] [--json]';
    }

    #[Override]
    public function requiresContainer(): bool
    {
        return true;
    }

    #[Override]
    public function supportsJson(): bool
    {
        return true;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $json = $this->hasFlag($arguments, '--json');
        $timeout = $this->timeout($arguments);
        if (null === $timeout) {
            $this->error('Usage: ' . $this->usage() . ' (the timeout is 1 to 300 seconds, 30 by default)');

            return self::EXIT['incomplete'];
        }

        $executor = $devkit->executor();
        $root = $devkit->context()->projectRoot;
        $directory = $this->workDirectory($executor->isContainerized() ? $devkit->context()->buildPath() : sys_get_temp_dir());

        try {
            $report = new DocumentationExampleRun($executor, $executor->isContainerized() ? 'php' : PHP_BINARY, $timeout)->run($root, $directory);
        } finally {
            $this->remove($directory);
        }

        $json ? $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) : $this->describe($report);

        return self::EXIT[$report['status']];
    }

    /**
     * The time limit of one example from `--timeout=<seconds>`, 30 without it; null when the arguments are
     * not `--json` and `--timeout` or the limit is outside 1 to 300 seconds.
     *
     * @param list<string> $arguments
     * @return positive-int|null
     */
    private function timeout(array $arguments): ?int
    {
        $known = array_filter($arguments, static fn(string $argument): bool => '--json' === $argument || str_starts_with($argument, '--timeout='));
        $value = $this->option($arguments, 'timeout', '30');
        if (\count($known) !== \count($arguments) || 1 !== preg_match('/^[1-9]\d{0,2}$/D', (string) $value) || (int) $value > 300) {
            return null;
        }

        return max(1, (int) $value);
    }

    /** A new directory for the programs: under the build directory in Docker mode, which the container sees. */
    private function workDirectory(string $parent): string
    {
        $directory = rtrim($parent, '/') . '/kcode-examples-' . bin2hex(random_bytes(8));
        if (! is_dir($parent)) {
            @mkdir($parent, 0o700, true);
        }
        @mkdir($directory, 0o700);

        return $directory;
    }

    private function remove(string $directory): void
    {
        $files = glob($directory . '/*.php');
        foreach (false === $files ? [] : $files as $file) {
            @unlink($file);
        }
        @rmdir($directory);
    }

    /** @param Report $report */
    private function describe(array $report): void
    {
        $this->banner('KaririCode Devkit — Documentation examples');
        $this->line();
        foreach ($report['examples'] as $outcome) {
            $this->outcome($outcome, $report['timeoutSeconds']);
        }

        if ('' !== $report['message']) {
            $this->line('  ' . self::MARKS['incomplete'] . ' ' . $report['message']);
        }

        $summary = $report['summary'];
        $this->line();
        $this->line(\sprintf(
            '  %d %s: %d passed, %d failed, %d illustrative not run. Result: %s.',
            $summary['examples'],
            1 === $summary['examples'] ? 'example' : 'examples',
            $summary['passed'],
            $summary['failed'],
            $summary['skipped'],
            $report['status'],
        ));
    }

    /** @param Outcome $outcome */
    private function outcome(array $outcome, int $timeout): void
    {
        $note = match ($outcome['status']) {
            'timeout' => ' (stopped after ' . $timeout . ' s)',
            'skipped' => ' (illustrative, not run)',
            default => '',
        };
        $this->line('  ' . self::MARKS[$outcome['status']] . ' ' . $outcome['path'] . ':' . $outcome['line'] . $note);
        foreach ('' === $outcome['output'] ? [] : explode("\n", $outcome['output']) as $line) {
            $this->line('      ' . $line);
        }
    }
}
