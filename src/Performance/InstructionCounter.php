<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Exception\MissingMeasuredRuntimeRecordException;
use KaririCode\Devkit\Exception\PerformanceRunFailureException;

/**
 * Counts with Valgrind's Cachegrind the instructions of one steady pass of a workload.
 *
 * The count is deterministic for one PHP build and one input, so one measurement is enough and a
 * change of 1% is visible; wall-clock time is not. Each run disables PCOV and Xdebug, by option and
 * for Xdebug by environment too, whose instrumentation is not the program's and whose loaded PCOV
 * turns the JIT off, and prepends the probe of RuntimeRecord. A run that did not execute in the
 * requested mode is refused.
 */
final readonly class InstructionCounter
{
    /** XDEBUG_MODE overrides xdebug.mode, so the environment of the run turns it off as well. */
    private const array VALGRIND = ['env', 'XDEBUG_MODE=off', 'valgrind', '--tool=cachegrind', '--cache-sim=no', '--cachegrind-out-file=/dev/null'];

    /**
     * @param string       $probe   A file holding RuntimeRecord::PROBE, readable where PHP runs, in a directory
     *                              only the user can write: the run writes its record beside it
     * @param list<string> $options More php options for every run, such as `-d zend.enable_gc=0`
     * @param string       $php     The PHP binary, by name on PATH or by path
     */
    public function __construct(
        private ProcessExecutor $executor,
        private string $probe,
        private array $options = [],
        private string $php = 'php',
    ) {}

    /**
     * The command line of one run of the workload with the given number of passes.
     *
     * @return list<string>
     */
    public function command(Workload $workload, RunMode $mode, int $passes): array
    {
        return [
            ...self::VALGRIND,
            '--log-file=' . $this->probe . '.valgrind.log',
            $this->php,
            '-d', 'pcov.enabled=0',
            '-d', 'xdebug.mode=off',
            ...$this->options,
            ...$mode->flags(),
            '-d', 'auto_prepend_file=' . $this->probe,
            $workload->script,
            (string) $passes,
            ...$workload->arguments,
        ];
    }

    public function steadyPass(Workload $workload, RunMode $mode): SteadyPass
    {
        return new SteadyPass(
            $mode,
            $this->run($workload, $mode, $workload->warmup + 1),
            $this->run($workload, $mode, $workload->warmup + 2),
        );
    }

    private function run(Workload $workload, RunMode $mode, int $passes): InstructionRun
    {
        $recordFile = $this->probe . '.json';
        $logFile = $this->probe . '.valgrind.log';
        @unlink($recordFile);
        @unlink($logFile);
        clearstatcache(true, $logFile);
        if (file_exists($logFile) || is_link($logFile)) {
            throw PerformanceRunFailureException::executionFailed(workload: $workload, passes: $passes, mode: $mode, exitCode: 2);
        }
        $result = $this->executor->execute('valgrind', $this->command($workload, $mode, $passes), true, 3600);
        $record = (string) @file_get_contents($recordFile);
        $log = $this->readLog($logFile);
        @unlink($recordFile);
        @unlink($logFile);
        $instructions = CachegrindLog::instructions($log);

        if (! $result->success || null === $instructions) {
            throw PerformanceRunFailureException::executionFailed(workload: $workload, passes: $passes, mode: $mode, exitCode: $result->exitCode);
        }

        try {
            $runtime = RuntimeRecord::fromJson($record);
        } catch (MissingMeasuredRuntimeRecordException $exception) {
            throw PerformanceRunFailureException::missingRuntimeRecord($exception);
        }

        if (null !== $mode->refusal($runtime)) {
            throw PerformanceRunFailureException::unexpectedMode($mode, $runtime);
        }

        return new InstructionRun($instructions, $runtime);
    }

    private function readLog(string $path): string
    {
        clearstatcache(true, $path);
        $status = @lstat($path);
        if (false === $status || 0o100000 !== ($status['mode'] & 0o170000) || 1 !== $status['nlink']
            || $status['size'] > CachegrindLog::MAX_BYTES) {
            return '';
        }

        return (string) @file_get_contents($path, false, null, 0, CachegrindLog::MAX_BYTES + 1);
    }
}
