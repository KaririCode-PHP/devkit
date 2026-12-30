<?php

declare(strict_types=1);

// The launcher writes the validated period beside this private probe.
if (! extension_loaded('excimer')) {
    exit(78);
}

$period = file_get_contents(__DIR__ . '/period.txt');
if ($period === false) {
    exit(1);
}
$period = (int) $period;
$profiler = new ExcimerProfiler();
$profiler->setPeriod((float) $period / 1000.0);
$profiler->setEventType(EXCIMER_REAL);
$profiler->setMaxDepth(24);
$records = 0;
$dropped = 0;
$stacks = [];
$record = static function (ExcimerLog $log) use (&$records, &$dropped, &$stacks): void {
    foreach ($log as $sample) {
        if (! $sample instanceof ExcimerLogEntry) {
            continue;
        }
        ++$records;
        $frames = [];
        foreach ($sample->getTrace() as $frame) {
            if (! is_array($frame)) {
                continue;
            }
            $function = $frame['function'] ?? '';
            $class = $frame['class'] ?? '';
            // Anonymous and closure names can embed local filesystem paths.
            $class = is_string($class) && preg_match('/\A[a-zA-Z_\\\\][a-zA-Z0-9_\\\\]{0,159}\z/', $class) === 1 ? $class : '';
            $function = is_string($function) && preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]{0,79}\z/', $function) === 1 ? $function : '[internal]';
            $frames[] = $class === '' ? $function : $class . '::' . $function;
        }
        $key = implode(';', $frames);
        if (! isset($stacks[$key]) && count($stacks) >= 64) {
            ++$dropped;

            continue;
        }
        $stacks[$key] = ($stacks[$key] ?? 0) + 1;
    }
};

$profiler->setFlushCallback($record, 32);
register_shutdown_function(static function () use ($profiler, $record, $period, &$records, &$dropped, &$stacks): void {
    $profiler->stop();
    // Without a flush callback, flush returns the remaining log to this caller.
    $profiler->clearFlushCallback();
    $record($profiler->flush());
    arsort($stacks, SORT_NUMERIC);
    $series = [];
    foreach ($stacks as $stack => $count) {
        $series[] = ['stack' => explode(';', $stack), 'records' => $count];
    }
    file_put_contents(__DIR__ . '/profile.json', json_encode([
        'provider' => 'excimer',
        'provider_version' => phpversion('excimer'),
        'php_version' => PHP_VERSION,
        'period_ms' => $period,
        'sample_records' => $records,
        'dropped_records' => $dropped,
        'stacks' => $series,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
});
$profiler->start();
