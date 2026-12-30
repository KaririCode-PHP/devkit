<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DocumentationExampleRun;
use KaririCode\Devkit\Documentation\ExampleOutcome;
use KaririCode\Devkit\Documentation\ExampleRunRecord;
use KaririCode\Devkit\Documentation\ExampleRunReport;
use KaririCode\Devkit\Documentation\ExampleRunStatus;
use KaririCode\Devkit\Documentation\ExampleStatus;
use Override;

use const PHP_BINARY;

/**
 * Runs the PHP examples of a project's documentation, each in a fresh process, as the KaririCode Specification (§17.3)
 * asks: those of the README, of docs/ (decision records excepted) and of the docblocks of src/. Unlike the other
 * `docs:*` commands it runs the project's code, as `kcode test` does, inside the project container in Docker mode. The
 * result is passed (exit 0), failed (exit 1) or incomplete (exit 2): an example that cannot run because the project has
 * no autoloader, or because PHP cannot start, never passes.
 *
 * @internal
 */
final class DocumentationExamplesRunCommand extends AbstractCommand
{
    /** The longest time that `--timeout` can give an example. */
    private const int MAX_TIMEOUT_SECONDS = 300;

    /** The programs hold the code of the project, so only the user who runs the command reads them. */
    private const int DIRECTORY_MODE = 0o700;

    /** The random bytes in the name of the directory of a run, which keep two runs apart. */
    private const int RUN_ID_BYTES = 8;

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

    /** No example ran: 1 would say that one failed. */
    #[Override]
    public function failed(array $arguments, int $status): int
    {
        return ExampleRunStatus::Incomplete->exitCode();
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $json = $this->hasFlag($arguments, '--json');
        $timeout = $this->timeout($arguments);
        if (null === $timeout) {
            $this->error(\sprintf('Usage: %s (the timeout is 1 to %d seconds, %d by default)', $this->usage(), self::MAX_TIMEOUT_SECONDS, DocumentationExampleRun::DEFAULT_TIMEOUT_SECONDS));

            return ExampleRunStatus::Incomplete->exitCode();
        }

        $executor = $devkit->executor();
        $root = $devkit->context()->projectRoot;
        $directory = $this->workDirectory($executor->isContainerized() ? $devkit->context()->buildPath() : sys_get_temp_dir());

        try {
            $report = new DocumentationExampleRun($executor, $executor->isContainerized() ? 'php' : PHP_BINARY, $timeout)->run($root, $directory);
        } finally {
            $this->remove($directory);
        }

        $json ? $this->line(json_encode(ExampleRunRecord::fields($report), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) : $this->describe($report);

        return $report->status->exitCode();
    }

    /**
     * The time limit of one example from `--timeout=<seconds>`, or the default without it; null when an argument
     * is neither `--json` nor `--timeout`, or when the limit is not between one second and the longest one.
     *
     * @param list<string> $arguments
     * @return positive-int|null
     */
    private function timeout(array $arguments): ?int
    {
        $known = array_filter($arguments, static fn(string $argument): bool => '--json' === $argument || str_starts_with($argument, '--timeout='));
        $value = $this->option($arguments, 'timeout', (string) DocumentationExampleRun::DEFAULT_TIMEOUT_SECONDS);
        if (\count($known) !== \count($arguments) || null === $value || 1 !== preg_match('/^[1-9]\d{0,2}$/D', $value) || (int) $value > self::MAX_TIMEOUT_SECONDS) {
            return null;
        }

        return max(1, (int) $value);
    }

    /** A new directory for the programs: under the build directory in Docker mode, which the container sees. */
    private function workDirectory(string $parent): string
    {
        $directory = rtrim($parent, '/') . '/kcode-examples-' . bin2hex(random_bytes(self::RUN_ID_BYTES));
        if (! is_dir($parent)) {
            @mkdir($parent, self::DIRECTORY_MODE, true);
        }
        @mkdir($directory, self::DIRECTORY_MODE);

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

    private function describe(ExampleRunReport $report): void
    {
        $this->banner('KaririCode Devkit — Documentation examples');
        $this->line();
        foreach ($report->outcomes as $outcome) {
            $this->outcome($outcome, $report->timeoutSeconds);
        }

        if ('' !== $report->message) {
            $this->line('  ' . $this->mark(ExampleStatus::Incomplete) . ' ' . $report->message);
        }

        $examples = \count($report->outcomes);
        $this->line();
        $this->line(\sprintf(
            '  %d %s: %d passed, %d failed, %d illustrative not run. Result: %s.',
            $examples,
            1 === $examples ? 'example' : 'examples',
            $report->count(ExampleStatus::Passed),
            $report->failures(),
            $report->count(ExampleStatus::Skipped),
            $report->status->value,
        ));
    }

    private function outcome(ExampleOutcome $outcome, int $timeout): void
    {
        $note = match ($outcome->status) {
            ExampleStatus::Timeout => ' (stopped after ' . $timeout . ' s)',
            ExampleStatus::Skipped => ' (illustrative, not run)',
            default => '',
        };
        $this->line('  ' . $this->mark($outcome->status) . ' ' . $outcome->example->path . ':' . $outcome->example->line . $note);
        foreach ('' === $outcome->output ? [] : explode("\n", $outcome->output) as $line) {
            $this->line('      ' . $line);
        }
    }

    /** The colored mark that a status prints before its example. */
    private function mark(ExampleStatus $status): string
    {
        return match ($status) {
            ExampleStatus::Passed => "\033[32m✓\033[0m",
            ExampleStatus::Failed, ExampleStatus::Timeout => "\033[31m✗\033[0m",
            ExampleStatus::Incomplete => "\033[33m?\033[0m",
            ExampleStatus::Skipped => "\033[2m-\033[0m",
        };
    }
}
