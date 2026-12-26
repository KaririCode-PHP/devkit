<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\NoConfiguredBenchmarkException;
use KaririCode\Devkit\Exception\PerformanceRunFailureException;
use KaririCode\Devkit\Exception\ValgrindUnavailableException;
use KaririCode\Devkit\Performance\BenchmarkPlan;
use KaririCode\Devkit\Performance\InstructionBaseline;
use KaririCode\Devkit\Performance\InstructionCounter;
use KaririCode\Devkit\Performance\InstructionGate;
use KaririCode\Devkit\Performance\PerformanceEvidence;
use KaririCode\Devkit\Performance\RuntimeRecord;
use KaririCode\Devkit\Performance\SteadyPass;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\Workspace;
use Override;
use RuntimeException;

/**
 * `kcode perf:cachegrind`: the instruction gate of the benchmarks devkit.php declares. Valgrind's
 * Cachegrind counts the instructions of one steady pass of each benchmark in each mode (OPcache,
 * tracing JIT, or none), and the gate compares them with the committed baseline (ADR-027).
 *
 * Exit 0 passed, 1 a lane regressed beyond the tolerance, 2 the gate could not decide: Valgrind is
 * missing, a run failed or did not execute in its mode, or the baseline lacks a lane.
 * `--update-baseline` takes no other option: the baseline it writes holds every configured mode,
 * measured in one run on one PHP build.
 *
 * @phpstan-import-type Verdict from InstructionGate
 */
final class PerfCachegrindCommand extends AbstractPerformanceCommand
{
    #[Override]
    public function name(): string
    {
        return 'perf:cachegrind';
    }

    #[Override]
    public function description(): string
    {
        return 'Count the instructions of the declared benchmarks with Valgrind and compare them with the baseline';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode perf:cachegrind [--mode=<plain,opcache,jit>] [--json] | kcode perf:cachegrind --update-baseline';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $json = \in_array('--json', $arguments, true);
        $update = \in_array('--update-baseline', $arguments, true);
        $mode = $this->option($arguments, 'mode');
        if ([] !== array_diff($arguments, ['--json', '--update-baseline', '--mode=' . ($mode ?? '')]) || '' === $mode) {
            $this->error('Usage: ' . $this->usage());

            return 2;
        }
        if ($update && ['--update-baseline'] !== $arguments) {
            $this->error('--update-baseline takes no other option: the baseline holds every mode of performance.modes, measured in one run.');

            return 2;
        }

        try {
            $context = $devkit->context();
            $plan = BenchmarkPlan::fromArray($context->performance, $context->projectRoot, Specification::bundled()->performance);
            $plan = null === $mode ? $plan : $plan->withModes($mode);
            $measured = $this->measure($devkit, $plan);

            return $update ? $this->record($plan, $measured, $this->baselineFile($devkit, $plan)) : $this->check($devkit, $plan, $measured, $json);
        } catch (DevkitException|InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return 2;
        }
    }

    /** @return array<string, SteadyPass> By lane */
    private function measure(Devkit $devkit, BenchmarkPlan $plan): array
    {
        if ([] === $plan->benchmarks) {
            throw NoConfiguredBenchmarkException::notDeclared();
        }
        if (! $devkit->executor()->execute('valgrind', ['valgrind', '--version'], true, 60)->success) {
            throw ValgrindUnavailableException::notInstalled();
        }

        $workspace = $this->privateDirectory($devkit);
        $measured = [];

        try {
            $counter = new InstructionCounter($devkit->executor(), $this->privateFile($workspace, 'probe.php', RuntimeRecord::PROBE));
            foreach ($plan->benchmarks as $benchmark) {
                foreach ($plan->modes as $mode) {
                    fwrite(STDERR, 'perf:cachegrind: ' . InstructionGate::lane($benchmark, $mode) . PHP_EOL);
                    $measured[InstructionGate::lane($benchmark, $mode)] = $counter->steadyPass($benchmark->workload, $mode);
                }
            }
        } finally {
            Workspace::remove($workspace);
        }

        return $measured;
    }

    /** @param array<string, SteadyPass> $measured */
    private function record(BenchmarkPlan $plan, array $measured, string $file): int
    {
        $baseline = new InstructionGate($plan)->baseline($measured, $this->phpVersion($measured));
        if (! DocumentFile::writable($file) || ! DocumentFile::write($file, $baseline->toJson())) {
            $this->error('Cannot write the instruction baseline ' . $file . '.');

            return 2;
        }
        $this->info(\sprintf('Recorded %d lane(s) measured on PHP %s in %s; review the change before you commit it.', \count($measured), $baseline->phpVersion, $file));

        return 0;
    }

    /** @param array<string, SteadyPass> $measured */
    private function check(Devkit $devkit, BenchmarkPlan $plan, array $measured, bool $json): int
    {
        $file = $this->baselineFile($devkit, $plan);
        $bytes = DocumentFile::read($file, 1_048_576);
        if (null === $bytes) {
            $this->error('No instruction baseline at ' . $file . ': run kcode perf:cachegrind --update-baseline and commit the file after review.');

            return 2;
        }

        try {
            $baseline = InstructionBaseline::fromJson($bytes);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return 2;
        }

        $phpVersion = $this->phpVersion($measured);
        $outcome = new InstructionGate($plan)->evaluate($measured, $baseline, $phpVersion);
        $evidence = new PerformanceEvidence('perf:cachegrind', $this->revision($devkit), $outcome['status'], [], [
            'measured_php_version' => $phpVersion,
            'baseline_php_version' => $baseline->phpVersion,
            'tolerance' => $plan->tolerance,
            'lanes' => $outcome['lanes'],
        ]);

        return $json ? $this->printEvidence($evidence) : $this->summary($evidence, $outcome['lanes'], $plan->tolerance);
    }

    /**
     * @param list<Verdict>       $lanes
     */
    private function summary(PerformanceEvidence $evidence, array $lanes, float $tolerance): int
    {
        $this->line(\sprintf('perf:cachegrind %s (tolerance %.1f%%)', $evidence->status, $tolerance * 100.0));
        foreach ($lanes as $lane) {
            $this->line(\sprintf(
                '  %-32s %15s instructions%s  %s',
                $lane['benchmark'] . '/' . $lane['mode'],
                number_format($lane['instructions']),
                null === $lane['change'] ? '' : \sprintf('  %+.2f%%', $lane['change'] * 100.0),
                $lane['verdict'],
            ));
        }
        if (\in_array('undecided', array_column($lanes, 'verdict'), true)) {
            $this->error('A lane is missing from the baseline, or the baseline counts come from another PHP version: run --update-baseline on the reference build and review the change.');
        }
        if (\in_array('improved', array_column($lanes, 'verdict'), true)) {
            $this->info('A lane improved beyond the tolerance: --update-baseline records it.');
        }

        return $evidence->exitCode();
    }

    private function baselineFile(Devkit $devkit, BenchmarkPlan $plan): string
    {
        return str_starts_with($plan->baseline, '/') ? $plan->baseline : $devkit->context()->rootPath($plan->baseline);
    }

    /** @param array<string, SteadyPass> $measured */
    private function phpVersion(array $measured): string
    {
        $version = null;
        foreach ($measured as $pass) {
            $version ??= $pass->longer->record->phpVersion;
            if ($version !== $pass->longer->record->phpVersion) {
                throw PerformanceRunFailureException::inconsistentRuntime();
            }
        }

        return $version ?? \PHP_VERSION;
    }
}
