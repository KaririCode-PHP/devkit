<?php

declare(strict_types=1);

/*
 * Line-coverage evidence for `kcode coverage:evidence`: every executable line under src/ of the
 * repository, with the tests that covered it, from the PHP coverage report of a PHPUnit run.
 *
 * Usage: kcode coverage:evidence <coverage.php> <repository> <revision> <run_id> <output.json>
 *
 * A PHP coverage report is serialized PHP and loading it executes it: give this script only a
 * report your own trusted PHPUnit run wrote.
 *
 * The lines come from CodeCoverage::getData()->lineCoverage(), which php-code-coverage marks
 * internal. No public API of it gives the same data: the XML report leaves out the executable
 * lines no test covered, and the Clover and Cobertura reports keep only the lines of classes,
 * traits and functions, which leaves out the methods of an enum. The test of this script runs it
 * on a report that PHPUnit writes, so a change of that API fails there.
 */

use SebastianBergmann\CodeCoverage\CodeCoverage;

/**
 * Every line of each file in the report: null when the line is not executable, otherwise the IDs
 * of the tests that covered it, an empty list when none did.
 *
 * This is the one call to the internal API described above. AGENTS.md lists its suppression with
 * the others that mark code doing on purpose what Psalm forbids (ADR-021).
 *
 * @return array<string, array<int, null|list<string>>>
 *
 * @psalm-suppress InternalMethod
 */
function testsPerLine(CodeCoverage $coverage): array
{
    return $coverage->getData()->lineCoverage();
}

/**
 * The IDs of the tests that covered one line. The declared type of an internal API is no promise, so it is checked.
 *
 * @return list<string>
 */
function testIds(mixed $ids): array
{
    if (! is_array($ids)) {
        throw new RuntimeException('Invalid coverage line');
    }

    return array_map(static fn(mixed $id): string => is_string($id) ? $id : throw new RuntimeException('Invalid coverage line'), array_values($ids));
}

/**
 * The arguments of the command line, without the name of the script.
 *
 * @param list<string> $argv
 *
 * @return list<string>
 */
function coverageArguments(array $argv): array
{
    return array_slice($argv, 1);
}

// Report failures independently of the host PHP display_errors and log_errors settings.
set_exception_handler(static function (Throwable $failure): never {
    fwrite(STDERR, $failure->getMessage() . PHP_EOL);
    exit(2);
});

$arguments = coverageArguments($argv);
if (count($arguments) !== 5) {
    fwrite(STDERR, "Usage: kcode coverage:evidence <coverage.php> <repository> <revision> <run_id> <output.json>\n");
    exit(2);
}
[$input, $repository, $revision, $run, $output] = $arguments;

$workingDirectory = getcwd();
if ($workingDirectory === false) {
    throw new RuntimeException('Project directory unavailable.');
}
$autoloader = $workingDirectory . '/.kcode/vendor/autoload.php';
if (! is_file($autoloader)) {
    throw new RuntimeException('PHPUnit is not installed in .kcode/vendor; run kcode init first.');
}
require $autoloader;

$root = realpath($repository);
if ($root === false || ! is_dir($root . '/src') || $revision === '' || $run === '') {
    throw new RuntimeException('Invalid repository or evidence identity');
}

if (! is_file($input) || ! is_readable($input)) {
    throw new RuntimeException('Cannot read coverage report ' . $input . '; write it with kcode test --coverage-php ' . $input . '.');
}
$coverage = require $input;
if (! $coverage instanceof CodeCoverage) {
    throw new RuntimeException('Expected PHPUnit CodeCoverage report');
}

$prefix = $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR;
$lines = [];
$unmapped = [];
foreach (testsPerLine($coverage) as $file => $entries) {
    $absolute = realpath($file);
    if ($absolute === false) {
        throw new RuntimeException('Coverage source not found: ' . $file);
    }
    if (! str_starts_with($absolute, $prefix)) {
        throw new RuntimeException('Coverage source outside repository src: ' . $file);
    }

    $path = 'src/' . str_replace(DIRECTORY_SEPARATOR, '/', substr($absolute, strlen($prefix)));
    $mapped = [];
    foreach ($entries as $line => $ids) {
        // A line without data is not executable; an executable line no test covered has an empty list.
        if ($ids === null) {
            continue;
        }
        if ($line < 1) {
            throw new RuntimeException('Invalid coverage line');
        }

        $tests = [];
        foreach (testIds($ids) as $id) {
            // PHPUnit IDs are Class::method or Class::method#dataset. Dataset IDs are deliberately
            // retained as unresolved: the raw ID alone cannot tell a named numeric dataset from an index.
            if (preg_match('/\A([^:#]+)::([^:#]+)\z/', $id, $match) !== 1) {
                $unmapped[$id] = true;
                // Keep a distinct identity so downstream timing stays missing.
                $tests[$id] = ['class_name' => '@unresolved-coverage-id', 'test' => $id];

                continue;
            }

            $tests[$id] = ['class_name' => $match[1], 'test' => $match[2]];
        }
        ksort($tests);
        $mapped[$line] = array_values($tests);
    }
    ksort($mapped, SORT_NUMERIC);
    $lines[$path] = (object) $mapped;
}
ksort($lines);
ksort($unmapped);
if ($lines === []) {
    throw new RuntimeException('No source coverage evidence');
}

$result = [
    'revision' => $revision,
    'run_id' => $run,
    'lines' => (object) $lines,
    'unresolved_test_ids' => array_keys($unmapped),
    'interpretation' => 'Baseline line coverage; not actual Infection test selection.',
];
if (@file_put_contents($output, json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL) === false) {
    throw new RuntimeException('Could not write coverage evidence: ' . $output);
}
