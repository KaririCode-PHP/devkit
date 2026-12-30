<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\NoConfiguredBenchmarkException;
use KaririCode\Devkit\Exception\ValgrindUnavailableException;
use KaririCode\Devkit\Performance\BenchmarkPlan;
use KaririCode\Devkit\Performance\BenchmarkPlanReader;
use KaririCode\Devkit\Performance\InstructionBaselineReader;
use KaririCode\Devkit\Performance\InstructionBaselineRecord;
use KaririCode\Devkit\Performance\InstructionCounter;
use KaririCode\Devkit\Performance\InstructionGate;
use KaririCode\Devkit\Performance\InstructionOutcome;
use KaririCode\Devkit\Performance\LaneVerdict;
use KaririCode\Devkit\Performance\PerformanceEvidence;
use KaririCode\Devkit\Performance\RuntimeRecord;
use KaririCode\Devkit\Performance\SteadyPass;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\DocumentWrite;
use KaririCode\Devkit\Security\Workspace;
use Override;
use RuntimeException;

/**
 * Fails when a benchmark that devkit.php declares needs more instructions than the committed baseline allows (`kcode
 * perf:cachegrind`). Valgrind's Cachegrind counts the instructions of one steady pass of each benchmark in each mode
 * (OPcache, tracing JIT, or none), and the gate compares them with the baseline (ADR-027).
 *
 * Exit 0 passed, 1 a lane regressed beyond the tolerance, 2 the gate could not decide: Valgrind is missing, a run
 * failed or did not execute in its mode, or the baseline lacks a lane or counted it on another PHP version.
 * `--update-baseline` takes no other option: the baseline it writes holds every configured mode, measured in one run on
 * one PHP build.
 *
 * @internal
 */
final class PerfCachegrindCommand extends AbstractPerformanceCommand
{
    /** The largest baseline file that is read: 1 MiB. */
    private const int BASELINE_BYTES = 1_048_576;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 8;

    /** The longest that Valgrind may take to say its version. */
    private const int VERSION_SECONDS = 60;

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
            $plan = BenchmarkPlanReader::read($context->performance, $context->projectRoot, Specification::bundled()->performance);
            $plan = null === $mode ? $plan : $plan->withModes(BenchmarkPlanReader::modes(explode(',', $mode)));
            $measured = $this->measure($devkit, $plan);
        } catch (DevkitException|InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return 2;
        }

        return $update ? $this->record($plan, $measured, $this->baselineFile($devkit, $plan)) : $this->check($devkit, $plan, $measured, $json);
    }

    /** @return array<string, SteadyPass> By lane */
    private function measure(Devkit $devkit, BenchmarkPlan $plan): array
    {
        if ([] === $plan->benchmarks) {
            throw NoConfiguredBenchmarkException::notDeclared();
        }
        if (! $devkit->executor()->execute('valgrind', ['valgrind', '--version'], timeoutSeconds: self::VERSION_SECONDS)->success) {
            throw ValgrindUnavailableException::notInstalled();
        }

        $workspace = $this->privateDirectory($devkit);
        $measured = [];

        try {
            $counter = new InstructionCounter($devkit->executor(), $this->privateFile($workspace, 'probe.php', RuntimeRecord::PROBE));
            foreach ($plan->benchmarks as $benchmark) {
                foreach ($plan->modes as $mode) {
                    TerminalOutput::send(STDERR, 'perf:cachegrind: ' . InstructionGate::lane($benchmark, $mode) . PHP_EOL);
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
        // The fraction of a whole ratio is kept, because the reader takes an integer for a damaged file.
        $bytes = json_encode(InstructionBaselineRecord::fields($baseline), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n";
        if (! DocumentFile::writable($file) || DocumentWrite::Failed === DocumentFile::write($file, $bytes)) {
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
        $bytes = DocumentFile::read($file, self::BASELINE_BYTES);
        if (null === $bytes) {
            $this->error('No instruction baseline at ' . $file . ': run kcode perf:cachegrind --update-baseline and commit the file after review.');

            return 2;
        }

        try {
            $baseline = InstructionBaselineReader::read(Decoded::map(json_decode($bytes, true, self::MAX_DEPTH)) ?? []);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return 2;
        }

        $outcome = new InstructionGate($plan)->evaluate($measured, $baseline, $this->phpVersion($measured));
        $evidence = new PerformanceEvidence($this->revision($devkit), $outcome);

        return $json ? $this->printEvidence($evidence) : $this->summary($outcome);
    }

    private function summary(InstructionOutcome $outcome): int
    {
        $status = $outcome->status();
        $this->line(\sprintf('perf:cachegrind %s (tolerance %.1f%%)', $status->value, $outcome->tolerance * 100.0));
        foreach ($outcome->lanes as $lane) {
            $this->line(\sprintf(
                '  %-32s %15s instructions%s  %s',
                $lane->benchmark . '/' . $lane->pass->mode->value,
                number_format($lane->pass->instructions),
                null === $lane->change ? '' : \sprintf('  %+.2f%%', $lane->change * 100.0),
                $lane->verdict->value,
            ));
        }
        if ($outcome->contains(LaneVerdict::Undecided)) {
            $this->error('A lane is missing from the baseline, or the baseline counts come from another PHP version: run --update-baseline on the reference build and review the change.');
        }
        if ($outcome->contains(LaneVerdict::Improved)) {
            $this->info('A lane improved beyond the tolerance: --update-baseline records it.');
        }

        return $status->exitCode();
    }

    private function baselineFile(Devkit $devkit, BenchmarkPlan $plan): string
    {
        return str_starts_with($plan->baseline, '/') ? $plan->baseline : $devkit->context()->rootPath($plan->baseline);
    }

    /** @param array<string, SteadyPass> $measured */
    private function phpVersion(array $measured): string
    {
        $first = reset($measured);

        return false === $first ? \PHP_VERSION : $first->longer->record->phpVersion;
    }
}
