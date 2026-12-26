<?php

declare(strict_types=1);

/** Real Valgrind regression, independent of the stand-in used by the unit suite. */
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Performance\InstructionCounter;
use KaririCode\Devkit\Performance\RunMode;
use KaririCode\Devkit\Performance\RuntimeRecord;
use KaririCode\Devkit\Performance\Workload;
use KaririCode\Devkit\Security\Workspace;

require __DIR__ . '/../vendor/autoload.php';

$directory = Workspace::create('kcode-corrupt-commentary-');
if (null === $directory) {
    fwrite(STDERR, "Cannot create the proof workspace.\n");
    exit(2);
}

try {
    $probe = $directory . '/probe.php';
    $work = $directory . '/work.php';
    if (false === file_put_contents($probe, RuntimeRecord::PROBE)
        || false === file_put_contents($work, <<<'WORKLOAD'
            <?php
            $passes = (int) $argv[1];
            fwrite(STDERR, sprintf("==1== I refs: %d\n", 1000 + 100 * $passes));
            $sum = 0;
            for ($pass = 0; $pass < $passes; $pass++) {
                for ($i = 0; $i < 10000; $i++) {
                    $sum += $i;
                }
            }
            echo $sum, PHP_EOL;
            WORKLOAD)) {
        throw new RuntimeException('Cannot create real proof inputs.');
    }
    $executor = new ProcessExecutor($directory);
    $located = $executor->execute('valgrind', ['sh', '-c', 'command -v valgrind'], false, 10);
    $real = trim($located->stdout);
    if (! $located->success || ! str_starts_with($real, '/') || ! is_executable($real)) {
        throw new RuntimeException('Real Valgrind is unavailable.');
    }
    $launcher = $directory . '/valgrind';
    // Retain the actual commentary before InstructionCounter removes its private log.
    // The wrapper delegates every argument to real Valgrind, never synthesizes a count.
    if (false === file_put_contents($launcher, <<<'SH'
        #!/bin/sh
        set -eu
        report=
        for argument; do
            case "$argument" in --log-file=*) report="${argument#--log-file=}";; esac
            passes="$argument"
        done
        [ -n "$report" ]
        "$KCODE_PROOF_VALGRIND" "$@"
        cp -- "$report" "$KCODE_PROOF_DIR/raw-$passes.log"
        SH)
        || ! chmod($launcher, 0o700)) {
        throw new RuntimeException('Cannot create the real-tool recording launcher.');
    }
    $path = getenv('PATH');
    putenv('KCODE_PROOF_VALGRIND=' . $real);
    putenv('KCODE_PROOF_DIR=' . $directory);
    putenv('PATH=' . $directory . ':' . $path);

    try {
        $counter = new InstructionCounter($executor, $probe, ['-n'], PHP_BINARY);
        $measured = $counter->steadyPass(new Workload($work, [], 1), RunMode::Plain);
    } finally {
        putenv('PATH=' . $path);
        putenv('KCODE_PROOF_VALGRIND');
        putenv('KCODE_PROOF_DIR');
    }
    $raw = [];
    $hashes = [];
    foreach ([2, 3] as $passes) {
        $content = (string) file_get_contents($directory . '/raw-' . $passes . '.log');
        if (1 !== preg_match_all('/^==[0-9]+== I +refs: +([0-9,]+)$/m', $content, $matches)) {
            throw new RuntimeException('Real independent commentary was not produced.');
        }
        $raw[] = (int) str_replace(',', '', $matches[1][0]);
        $hashes[] = hash('sha256', $content);
    }
    $delta = $raw[1] - $raw[0];
    if (100 >= $delta || $delta !== $measured->instructions
        || [$measured->shorter->instructions, $measured->longer->instructions] !== $raw) {
        throw new RuntimeException(sprintf('Measured delta %d differs from independent delta %d.', $measured->instructions, $delta));
    }
    echo json_encode([
        'mode' => 'plain',
        'php_version' => PHP_VERSION,
        'candidate_stderr_delta' => 100,
        'counter_delta' => $measured->instructions,
        'independent_counts' => $raw,
        'independent_delta' => $delta,
        'commentary_sha256' => $hashes,
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
} finally {
    Workspace::remove($directory);
}
