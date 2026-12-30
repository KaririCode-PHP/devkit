<?php

declare(strict_types=1);

/*
 * The probe of `kcode perf:profile` (ADR-031). PHP loads it before the workload; it samples the stacks with
 * Excimer and writes profile.json beside itself when the workload ends. kcode copies it to a private directory
 * and writes the validated period, in milliseconds, to period.txt there.
 */

namespace KaririCode\Devkit\Quality\Profile;

use ExcimerLog;
use ExcimerLogEntry;
use ExcimerProfiler;

/** The exit statuses that end the process before the workload starts. */
const EXTENSION_MISSING = 78;
const PERIOD_UNREADABLE = 1;

/** The deepest frame that is sampled. */
const MAX_DEPTH = 24;

/** Excimer hands over its samples each time it holds this many. */
const SAMPLES_PER_FLUSH = 32;

/** The most distinct stacks that are kept; the samples of any other stack are counted as dropped. */
const MAX_STACKS = 64;

/** Counts the sampled stacks by the names of their frames. */
final class StackCounter
{
    private int $records = 0;
    private int $dropped = 0;

    /** @var array<string, int> The samples of each stack, by the names of its frames joined by ";" */
    private array $stacks = [];

    public function add(ExcimerLog $log): void
    {
        foreach ($log as $sample) {
            if ($sample instanceof ExcimerLogEntry) {
                $this->count($sample);
            }
        }
    }

    /** @return array<string, mixed> The profile, with the stacks sampled most often first */
    public function profile(int $period): array
    {
        arsort($this->stacks, SORT_NUMERIC);
        $stacks = [];
        foreach ($this->stacks as $stack => $records) {
            $stacks[] = ['stack' => explode(';', $stack), 'records' => $records];
        }

        return [
            'provider' => 'excimer',
            'provider_version' => phpversion('excimer'),
            'php_version' => PHP_VERSION,
            'period_ms' => $period,
            'sample_records' => $this->records,
            'dropped_records' => $this->dropped,
            'stacks' => $stacks,
        ];
    }

    private function count(ExcimerLogEntry $sample): void
    {
        ++$this->records;
        $stack = implode(';', array_filter(array_map(frame(...), $sample->getTrace()), \is_string(...)));
        if (! isset($this->stacks[$stack]) && \count($this->stacks) >= MAX_STACKS) {
            ++$this->dropped;

            return;
        }
        $this->stacks[$stack] = ($this->stacks[$stack] ?? 0) + 1;
    }
}

/**
 * The name of a frame; null when the entry of the trace is not a frame. The name of a closure or of an
 * anonymous class can embed a file path, so neither is written.
 */
function frame(mixed $frame): ?string
{
    if (! \is_array($frame)) {
        return null;
    }
    $class = named($frame['class'] ?? null, '/\A[a-zA-Z_\\\\][a-zA-Z0-9_\\\\]{0,159}\z/');
    $function = named($frame['function'] ?? null, '/\A[a-zA-Z_][a-zA-Z0-9_]{0,79}\z/') ?? '[internal]';

    return $class === null ? $function : $class . '::' . $function;
}

/**
 * The name when it has the given form, otherwise null.
 *
 * @param non-empty-string $form
 */
function named(mixed $name, string $form): ?string
{
    return \is_string($name) && preg_match($form, $name) === 1 ? $name : null;
}

/** Samples the workload from here on; false when the period cannot be read. It leaves no global variable to the workload. */
function start(): bool
{
    $period = file_get_contents(__DIR__ . '/period.txt');
    if ($period === false) {
        return false;
    }
    $counter = new StackCounter();
    $profiler = new ExcimerProfiler();
    $profiler->setPeriod((float) $period / 1000.0);
    $profiler->setEventType(EXCIMER_REAL);
    $profiler->setMaxDepth(MAX_DEPTH);
    $profiler->setFlushCallback($counter->add(...), SAMPLES_PER_FLUSH);
    register_shutdown_function(static function () use ($counter, $profiler, $period): void {
        $profiler->stop();
        // Without a flush callback, flush returns the remaining log to this caller.
        $profiler->clearFlushCallback();
        $counter->add($profiler->flush());
        file_put_contents(__DIR__ . '/profile.json', json_encode($counter->profile((int) $period), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    });
    $profiler->start();

    return true;
}

if (! \extension_loaded('excimer')) {
    exit(EXTENSION_MISSING);
}
if (! start()) {
    exit(PERIOD_UNREADABLE);
}
