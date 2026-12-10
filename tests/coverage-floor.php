<?php

declare(strict_types=1);

/**
 * Fails when the line coverage of src/ that a Clover report records is under a floor.
 *
 * Usage: php tests/coverage-floor.php <clover.xml> <percent>
 *
 * CI runs it after `kcode test --coverage`, which writes the report to .kcode/build/clover.xml. The
 * coverage counts the launcher processes the integration tests start (ADR-022).
 */
if (3 !== $argc || ! is_numeric($argv[2])) {
    fwrite(STDERR, "Usage: php tests/coverage-floor.php <clover.xml> <percent>\n");
    exit(2);
}
$report = @simplexml_load_file($argv[1]);
$metrics = false === $report ? [] : $report->xpath('/coverage/project/metrics');
if (! is_array($metrics) || 1 !== count($metrics)) {
    fwrite(STDERR, "No Clover report with project metrics at {$argv[1]}.\n");
    exit(2);
}
$lines = (int) $metrics[0]['statements'];
$covered = (int) $metrics[0]['coveredstatements'];
$floor = (float) $argv[2];
$percent = 0 === $lines ? 0.0 : 100 * $covered / $lines;
$passed = $percent >= $floor;
fwrite($passed ? STDOUT : STDERR, sprintf("Line coverage of src/: %.2f%% (%d of %d lines), floor %s%%.\n", $percent, $covered, $lines, $argv[2]));

exit($passed ? 0 : 1);
