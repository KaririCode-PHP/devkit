<?php

declare(strict_types=1);

// Standalone proof: the ordinary quality matrix does not require a native profiler.
require dirname(__DIR__) . '/vendor/autoload.php';

use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\ToolResult;

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

/** @param list<string> $arguments */
function profile(string $root, array $arguments): ToolResult
{
    $command = [PHP_BINARY, dirname(__DIR__) . '/bin/kcode', '--no-docker', 'perf:profile', ...$arguments];

    return new ProcessExecutor($root)->execute('kcode', $command, false, 40);
}

$root = Workspace::create('kcode-profile-proof-', [], sys_get_temp_dir());
check(is_string($root), 'Could not create isolated workload.');

try {
    file_put_contents($root . '/composer.json', '{"name":"tests/profile","require":{"php":">=8.4"}}');
    file_put_contents($root . '/busy.php', <<<'WORKLOAD'
        <?php
        function burnForSampling(): int
        {
            $deadline = hrtime(true) + 120_000_000;
            $n = 0;
            while (hrtime(true) < $deadline) {
                ++$n;
            }
            return $n;
        }
        echo 'discard-me ', burnForSampling();
        WORKLOAD);
    file_put_contents($root . '/failed.php', '<?php exit(9);');
    file_put_contents($root . '/short.php', '<?php return;');

    $bad = profile($root, ['../outside.php', '--json']);
    check(2 === $bad->exitCode, 'Workload outside the project was accepted.');
    $bad = profile($root, ['busy.php', '--period-ms=0', '--json']);
    check(2 === $bad->exitCode, 'Invalid sampling period was accepted.');
    $bad = profile($root, ['failed.php', '--json']);
    check(2 === $bad->exitCode && str_contains($bad->stderr, 'status 9'), 'Nonzero workload exit was not rejected.');
    $bad = profile($root, ['short.php', '--period-ms=1000', '--json']);
    check(2 === $bad->exitCode && str_contains($bad->stderr, 'No valid stack sample'), 'No samples was not rejected.');

    $result = profile($root, ['busy.php', '--period-ms=2', '--json']);
    check(0 === $result->exitCode, 'Native sampling failed: ' . $result->stderr);
    $record = json_decode($result->stdout, true, flags: JSON_THROW_ON_ERROR);
    check('excimer' === $record['provider'] && $record['sample_records'] > 0, 'Native samples are missing.');
    check($record['workload_sha256'] === hash_file('sha256', $root . '/busy.php'), 'Wrong workload fingerprint.');
    check(str_contains($result->stdout, 'burnForSampling') && ! str_contains($result->stdout, 'discard-me') && ! str_contains($result->stdout, $root), 'Expected frame absent, or raw workload output or file path leaked.');
    echo 'Native profiling and four incomplete-result controls passed.', PHP_EOL;
} finally {
    Workspace::remove($root);
}
