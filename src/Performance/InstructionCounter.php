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
 *
 * @internal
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
        @unlink($recordFile);
        $result = $this->executor->execute('valgrind', $this->command($workload, $mode, $passes), timeoutSeconds: 3600);
        $record = @file_get_contents($recordFile);
        @unlink($recordFile);

        if (! $result->success || 1 !== preg_match('/I\s+refs:\s+([\d,]+)/', $result->stderr, $match)) {
            throw PerformanceRunFailureException::executionFailed(workload: $workload, passes: $passes, mode: $mode, exitCode: $result->exitCode);
        }

        try {
            $runtime = false === $record ? throw MissingMeasuredRuntimeRecordException::notProduced() : RuntimeRecord::fromJson($record);
        } catch (MissingMeasuredRuntimeRecordException $exception) {
            throw PerformanceRunFailureException::missingRuntimeRecord($exception);
        }

        if (null !== $mode->refusal($runtime)) {
            throw PerformanceRunFailureException::unexpectedMode($mode, $runtime);
        }

        return new InstructionRun((int) str_replace(',', '', $match[1]), $runtime);
    }
}
