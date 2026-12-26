<?php

declare(strict_types=1);

/**
 * The proof of the rules of `kcode perf:audit` (ADR-027): a pattern becomes a rule only when a
 * real measurement shows that it costs what the rule says.
 *
 * Each rule has a directory tests/Fixtures/performance/<rule>/ with two workloads of the same
 * variants: flagged.php, the forms the rule reports, and clean.php, the forms its remedy
 * recommends. The proof checks two things:
 *
 * 1. perf-audit.php reports each variant of flagged.php once, under that rule, and nothing in clean.php.
 * 2. Valgrind counts the instructions of one steady pass of each variant at n, 2n and 4n items, in
 *    the modes of the proof: without OPcache, with OPcache and with the tracing JIT. Each doubling of
 *    the input must multiply the flagged form's instructions by at least 2^1.8 and the clean form's
 *    by at most 2^1.2: quadratic against linear, at every step and in every mode.
 *
 * The rules, the modes, the two exponents and the warm-up are those of §13.3 and §13.4 of the bundled
 * specification manifest; the proof refuses to run when its rules differ from the manifest's.
 *
 * PHP runs hermetic (`php -n`, OPcache loaded, PCOV and Xdebug off) with the cycle collector
 * disabled: its runs depend on a root buffer of 10,000 entries and make a count jump at sizes
 * that have nothing to do with the algorithm. Every run proves its mode through its runtime record,
 * written in a directory only the user can enter, which the proof removes when it ends.
 *
 * Usage: php tests/performance-proof.php [--jobs=<n>] [--report=<file.json>]   (Linux, Valgrind, after kcode init)
 * Exit 0 every rule proved, 1 a rule failed its proof, 2 the proof could not run.
 */

use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Core\SpecificationPerformance;
use KaririCode\Devkit\Exception\PerformanceMeasurementException;
use KaririCode\Devkit\Performance\InstructionCounter;
use KaririCode\Devkit\Performance\PerformanceRule;
use KaririCode\Devkit\Performance\RunMode;
use KaririCode\Devkit\Performance\RuntimeRecord;
use KaririCode\Devkit\Performance\Workload;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\Tests\Performance\ProofLaneReport;
use KaririCode\Devkit\Tests\Performance\ProofScanReport;

require __DIR__ . '/../vendor/autoload.php';

/** The variants of each rule's workloads. */
const PROOFS = [
    'KC-PERF-001' => ['in_array', 'array_search', 'property'],
    'KC-PERF-002' => ['append', 'prepend', 'property'],
    'KC-PERF-003' => ['empty-test', 'shift-in-condition', 'count-test', 'property'],
    'KC-PERF-004' => ['one-value', 'two-values', 'property'],
    'KC-PERF-005' => ['strict', 'loose', 'property'],
    'KC-PERF-006' => ['empty-test', 'returned-item', 'property'],
    'KC-PERF-007' => ['append', 'prepend', 'property'],
    'KC-PERF-008' => ['new-key', 'kept-value', 'property'],
];
/**
 * Reviewed source positions of each flagged variant, including the method delegated to by property.
 * Changing a proof fixture requires reviewing these expectations, independently of scanner output.
 */
const PROOF_HIT_LINES = [
    'KC-PERF-001' => ['in_array' => 30, 'array_search' => 38, 'property' => 19],
    'KC-PERF-002' => ['append' => 28, 'prepend' => 34, 'property' => 19],
    'KC-PERF-003' => ['empty-test' => 32, 'shift-in-condition' => 38, 'count-test' => 46, 'property' => 20],
    'KC-PERF-004' => ['one-value' => 28, 'two-values' => 34, 'property' => 19],
    'KC-PERF-005' => ['strict' => 40, 'loose' => 49, 'property' => 23],
    'KC-PERF-006' => ['empty-test' => 34, 'returned-item' => 41, 'property' => 21],
    'KC-PERF-007' => ['append' => 29, 'prepend' => 37, 'property' => 20],
    'KC-PERF-008' => ['new-key' => 29, 'kept-value' => 37, 'property' => 20],
];

/**
 * The n of the sizes n, 2n and 4n of each form. The flagged form needs no more to show its square; the
 * clean form runs on more items, where the fixed costs of a pass and the steps of the allocator no longer
 * weigh in a doubling.
 */
const SIZES = ['flagged' => 1000, 'clean' => 8000];
const ROOT = __DIR__ . '/..';

/** §13.3 and §13.4 of the bundled specification, read once: the rules, their proof and the warm-up. */
function standard(): SpecificationPerformance
{
    static $standard = null;

    try {
        return $standard ??= Specification::bundled()->performance;
    } catch (RuntimeException $exception) {
        fail($exception->getMessage());
    }
}

function fail(string $message): never
{
    fwrite(STDERR, 'performance proof: ' . $message . "\n");

    exit(2);
}

/** @return array{string, list<string>} The directory and the variants of a rule */
function proof(string $rule): array
{
    $proof = PROOFS[$rule] ?? fail('unknown rule ' . $rule);

    return [realpath(ROOT . '/tests/Fixtures/performance/' . $rule) ?: fail('no workloads for ' . $rule), $proof];
}

/**
 * One lane, run as a child process: every variant of both forms of one rule, at three sizes, in one mode.
 * Its probe and runtime records lie in the private directory of the proof.
 *
 * @return list<array{variant: string, form: string, sizes: list<int>, instructions: list<int>}>
 */
function lane(string $rule, RunMode $mode, string $workspace): array
{
    [$directory, $variants] = proof($rule);
    $executor = new ProcessExecutor(ROOT);
    // OPcache is part of PHP from 8.5 on; before, `php -n` has to load it.
    $builtIn = '1' === $executor->execute('php', [PHP_BINARY, '-n', '-r', 'echo (int) extension_loaded("Zend OPcache");'], false, 30)->stdout;
    $options = ['-n', ...($builtIn ? [] : ['-d', 'zend_extension=opcache']), '-d', 'zend.enable_gc=0', '-d', 'memory_limit=-1'];
    $probe = $workspace . '/' . $rule . '-' . $mode->value . '.php';
    if (! is_dir($workspace) || is_link($workspace) || false === file_put_contents($probe, RuntimeRecord::PROBE)) {
        fail('cannot write the probe in ' . $workspace);
    }
    $counter = new InstructionCounter($executor, $probe, $options, PHP_BINARY);
    $results = [];

    try {
        foreach ($variants as $variant) {
            foreach (['flagged', 'clean'] as $form) {
                $sizes = [SIZES[$form], 2 * SIZES[$form], 4 * SIZES[$form]];
                $counts = array_map(
                    static fn(int $size): int => $counter->steadyPass(new Workload($directory . '/' . $form . '.php', [(string) $size, $variant], standard()->warmup), $mode)->instructions,
                    $sizes,
                );
                $results[] = [
                    'variant' => $variant,
                    'form' => $form,
                    'sizes' => $sizes,
                    'instructions' => $counts,
                ];
            }
        }
    } catch (PerformanceMeasurementException $exception) {
        fail($rule . ' in mode ' . $mode->value . ': ' . $exception->getMessage());
    }

    return $results;
}

/** The report for precisely one workload. */
function scanned(string $file): mixed
{
    $scan = new ProcessExecutor(ROOT)->execute('perf-audit', [PHP_BINARY, ROOT . '/resources/quality/perf-audit.php', '--root=' . ROOT, $file], false, 120);
    if (! $scan->success) {
        fail('perf-audit.php did not scan ' . $file . ': ' . trim($scan->stderr));
    }

    return json_decode($scan->stdout);
}

/** Each flagged variant must be reported at its own reviewed position, and no clean variant may be reported. */
function scanProblems(string $rule): array
{
    [$directory, $variants] = proof($rule);
    $lines = PROOF_HIT_LINES[$rule] ?? [];
    if ($variants !== array_keys($lines) || count($lines) !== count(array_unique($lines))) {
        fail('the scanner expectations do not cover the proof variants of ' . $rule);
    }
    $digest = hash_file('sha256', ROOT . '/resources/quality/perf-audit.php') ?: fail('cannot hash the scanner');
    $subject = 'tests/Fixtures/performance/' . $rule;
    $problems = [];
    if (! ProofScanReport::matches(scanned($directory . '/flagged.php'), $subject . '/flagged.php', $rule, $digest, array_values($lines))) {
        $problems[] = $rule . ': flagged.php does not report exactly the expected variant positions';
    }
    if (! ProofScanReport::matches(scanned($directory . '/clean.php'), $subject . '/clean.php', $rule, $digest, [])) {
        $problems[] = $rule . ': clean.php does not provide an empty, complete scan report';
    }

    return $problems;
}

/** @param list<array{variant: string, form: string, sizes: list<int>, instructions: list<int>, exponents: list<float>}> $results */
function measurementProblems(string $rule, string $mode, array $results): array
{
    $problems = [];
    foreach ($results as $result) {
        $proved = ProofLaneReport::meetsThreshold($result['form'], $result['exponents'], standard()->quadraticAtLeast, standard()->linearAtMost);
        if (! $proved) {
            $problems[] = sprintf('%s %s %s in mode %s grew with exponents %s', $rule, $result['form'], $result['variant'], $mode, implode(', ', $result['exponents']));
        }
    }

    return $problems;
}

/**
 * Stops the lanes still running: each ends after the Valgrind run it is in, which takes seconds.
 *
 * @param array<string, array{resource, resource}> $running
 */
function stopLanes(array $running): void
{
    foreach ($running as [$process, $output]) {
        proc_terminate($process);
        fclose($output);
        proc_close($process);
    }
}

/**
 * Runs the lanes as child processes, at most $jobs at a time; the first that fails stops the others.
 *
 * @param list<array{string, string}> $lanes
 * @return array<string, list<array{variant: string, form: string, sizes: list<int>, instructions: list<int>, exponents: list<float>}>>
 */
function runLanes(array $lanes, int $jobs, string $workspace): array
{
    $running = [];
    $results = [];
    $next = 0;
    while (isset($lanes[$next]) || [] !== $running) {
        while (isset($lanes[$next]) && count($running) < $jobs) {
            [$rule, $mode] = $lanes[$next++];
            $process = proc_open([PHP_BINARY, __FILE__, '--lane=' . $rule . ':' . $mode, '--workspace=' . $workspace], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
            if (! is_resource($process)) {
                stopLanes($running);
                fail('cannot start a lane');
            }
            $running[$rule . ':' . $mode] = [$process, $pipes[1]];
        }
        foreach ($running as $key => [$process, $output]) {
            if (proc_get_status($process)['running']) {
                continue;
            }
            $json = stream_get_contents($output);
            fclose($output);
            $exit = proc_close($process);
            unset($running[$key]);
            $decoded = json_decode((string) $json, true);
            [$rule] = explode(':', $key, 2);
            [, $variants] = proof($rule);
            $verified = ProofLaneReport::fromRows($decoded, $variants, SIZES);
            if (0 !== $exit || null === $verified) {
                stopLanes($running);
                fail('lane ' . $key . ' could not measure');
            }
            $results[$key] = $verified;
            fwrite(STDERR, 'measured ' . $key . "\n");
        }
        usleep(100_000);
    }
    ksort($results);

    return $results;
}

$options = [];
foreach (array_slice($argv, 1) as $argument) {
    if (1 !== preg_match('/\A--(jobs|report|lane|workspace)=(.+)\z/s', $argument, $match)) {
        fail('usage: php tests/performance-proof.php [--jobs=<n>] [--report=<file.json>]');
    }
    $options[$match[1]] = $match[2];
}
if ('Linux' !== PHP_OS_FAMILY) {
    fail('the proof runs on Linux, where Valgrind does');
}

if (isset($options['lane'])) {
    [$rule, $mode] = explode(':', $options['lane'], 2) + ['', ''];
    echo json_encode(lane($rule, RunMode::tryFrom($mode) ?? fail('unknown mode ' . $mode), $options['workspace'] ?? fail('a lane needs --workspace')), JSON_THROW_ON_ERROR);

    exit(0);
}

if (! new ProcessExecutor(ROOT)->execute('valgrind', ['valgrind', '--version'], false, 30)->success) {
    fail('Valgrind is not installed');
}
if (! is_file(ROOT . '/.kcode/vendor/autoload.php')) {
    fail('the toolchain is not installed; run kcode init first');
}
if (array_keys(PROOFS) !== array_map(static fn(PerformanceRule $rule): string => $rule->value, PerformanceRule::cases())) {
    fail('every rule of PerformanceRule needs a proof, and every proof a rule');
}
if (array_keys(PROOFS) !== standard()->rules) {
    fail('the rules of the proof are not the rules of the bundled specification: ' . implode(', ', standard()->rules));
}

$problems = [];
foreach (array_keys(PROOFS) as $rule) {
    array_push($problems, ...scanProblems($rule));
}
$lanes = [];
foreach (array_keys(PROOFS) as $rule) {
    foreach (standard()->proofModes as $mode) {
        $lanes[] = [$rule, (RunMode::tryFrom($mode) ?? fail('the specification names an unknown mode ' . $mode))->value];
    }
}
$workspace = Workspace::create('kcode-proof-') ?? fail('cannot create a private directory');
register_shutdown_function(static fn() => Workspace::remove($workspace));
$measured = runLanes($lanes, max(1, (int) ($options['jobs'] ?? 4)), $workspace);

$report = ['php_version' => PHP_VERSION, 'quadratic_at_least' => standard()->quadraticAtLeast, 'linear_at_most' => standard()->linearAtMost, 'lanes' => []];
foreach ($measured as $key => $results) {
    [$rule, $mode] = explode(':', $key, 2);
    array_push($problems, ...measurementProblems($rule, $mode, $results));
    $report['lanes'][$key] = $results;
    foreach ($results as $result) {
        printf("%-11s %-7s %-7s %-18s %s  exponents %s\n", $rule, $mode, $result['form'], $result['variant'], implode(' ', $result['instructions']), implode(' ', $result['exponents']));
    }
}
$report['problems'] = $problems;
if (isset($options['report']) && false === file_put_contents($options['report'], json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n")) {
    fail('cannot write ' . $options['report']);
}

foreach ($problems as $problem) {
    fwrite(STDERR, 'not proved: ' . $problem . "\n");
}
echo [] === $problems ? "performance proof: every rule proved on PHP " . PHP_VERSION . "\n" : "performance proof: failed\n";

exit([] === $problems ? 0 : 1);
