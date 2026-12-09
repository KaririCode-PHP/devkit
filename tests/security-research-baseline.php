<?php

declare(strict_types=1);

/**
 * Baseline of the P4 research probes in tests/Fixtures/security-research: executes every probe to confirm
 * its label, then runs the real Psalm and Semgrep through `kcode security:scan` and compares what they
 * report with the labels. Needs Linux and `composer install` in this repository. Pins are computed from
 * the given executables, for this measurement only. Not part of the CI gates.
 *
 * Usage: php tests/security-research-baseline.php --composer=<file> --psalm=<file> --semgrep=<file>
 *            [--kcode=<launcher>]
 *
 * Exit code 0: every label is confirmed; 1: a label is contradicted; 2: the measurement did not run.
 */

(static function (array $argv): void {
    $options = [];
    foreach (array_slice($argv, 1) as $argument) {
        if (1 === preg_match('/\A--(composer|psalm|semgrep|kcode)=(.+)\z/s', $argument, $match)) {
            $options[$match[1]] = $match[2];
        }
    }
    $tools = [];
    foreach (['composer', 'psalm', 'semgrep'] as $name) {
        $tools[$name] = realpath($options[$name] ?? '');
    }
    $launcher = realpath($options['kcode'] ?? dirname(__DIR__) . '/bin/kcode');
    if ('Linux' !== PHP_OS_FAMILY || in_array(false, $tools, true) || false === $launcher || count($options) !== count($argv) - 1) {
        fwrite(STDERR, "Usage: php tests/security-research-baseline.php --composer=<file> --psalm=<file> --semgrep=<file> [--kcode=<launcher>] (Linux)\n");
        exit(2);
    }
    $probes = __DIR__ . '/Fixtures/security-research/src';
    $files = glob($probes . '/*.phps');
    if (false === $files || [] === $files) {
        fwrite(STDERR, "No probe found.\n");
        exit(2);
    }

    // Labels: one for every public method, on the line of its sink.
    $cases = [];
    foreach ($files as $file) {
        $name = basename($file, '.phps');
        $method = null;
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $index => $line) {
            if (1 === preg_match('/\A    public function (\w+)\(/', $line, $match)) {
                if (null !== $method) {
                    throw new RuntimeException('A probe has no label: ' . $name . '::' . $method);
                }
                $method = $match[1];
            }
            if (! str_contains($line, '// probe:')) {
                continue;
            }
            if (null === $method || 1 !== preg_match('~// probe: (vulnerable|safe) psalm-taint=(\S+) semgrep=(\S+) reference-flow=(?:reported|none|unsupported|not-applicable)\z~', $line, $match)) {
                throw new RuntimeException('Malformed label: ' . $name . ' line ' . ($index + 1));
            }
            $cases[] = [
                'file' => $name, 'method' => $method, 'line' => $index + 1, 'truth' => $match[1],
                'psalm-taint' => 'none' === $match[2] ? [] : explode('+', $match[2]),
                'semgrep' => 'none' === $match[3] ? [] : explode('+', $match[3]),
            ];
            $method = null;
        }
        if (null !== $method) {
            throw new RuntimeException('A probe has no label: ' . $name . '::' . $method);
        }
    }

    // Ground truth: a probe is vulnerable when a marker in the request reaches the output unescaped.
    $marker = '<i>MARK</i>';
    $contradicted = 0;
    foreach ($files as $file) {
        require $file;
    }
    foreach ($cases as $case) {
        $object = new ('Probe\\' . $case['file'])();
        $reached = false;
        foreach (1 === new ReflectionMethod($object, $case['method'])->getNumberOfParameters() ? [true, false] : [null] as $flag) {
            $_GET = ['q' => 'name=' . $marker];
            ob_start();
            null === $flag ? $object->{$case['method']}() : $object->{$case['method']}($flag);
            $reached = str_contains((string) ob_get_clean(), $marker) || $reached;
        }
        if ($reached !== ('vulnerable' === $case['truth'])) {
            ++$contradicted;
            fwrite(STDOUT, 'CONTRADICTED by execution: ' . $case['file'] . '::' . $case['method'] . PHP_EOL);
        }
    }
    $_GET = [];
    fwrite(STDOUT, sprintf("Executed %d probes: %d label(s) contradicted by execution.\n", count($cases), $contradicted));

    // Baseline: the two source detectors of the unified scan on a project made of the probes.
    $sandbox = sys_get_temp_dir() . '/kcode-research-baseline-' . bin2hex(random_bytes(8));
    if (! mkdir($sandbox . '/project/src', 0o700, true) || ! mkdir($sandbox . '/home', 0o700)) {
        throw new RuntimeException('Cannot create the sandbox.');
    }
    $sandbox = (string) realpath($sandbox);
    $project = $sandbox . '/project';

    /**
     * @param list<string> $command
     *
     * @return array{int, string}
     */
    $run = static function (array $command, string $directory) use ($sandbox): array {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, ['PATH' => dirname(PHP_BINARY) . ':/usr/bin:/bin', 'HOME' => $sandbox . '/home']);
        if (! is_resource($process)) {
            throw new RuntimeException('Cannot start: ' . basename($command[0]));
        }
        $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);

        return [proc_close($process), $output];
    };

    try {
        file_put_contents($project . '/composer.json', '{"name":"probe/research","autoload":{"psr-4":{"Probe\\\\":"src/"}}}' . "\n");
        foreach ($files as $file) {
            copy($file, $project . '/src/' . basename($file, '.phps') . '.php');
        }
        [$exit] = $run([PHP_BINARY, $tools['composer'], 'dump-autoload', '--no-interaction', '--no-plugins', '--no-scripts', '--quiet'], $project);
        if (0 !== $exit) {
            throw new RuntimeException('Cannot generate the autoloader of the probe project.');
        }
        $version = static function (array $command, string $pattern) use ($run, $sandbox): string {
            [, $output] = $run($command, $sandbox);

            return 1 === preg_match($pattern, $output, $match) ? $match[1] : throw new RuntimeException('Cannot read a tool version.');
        };
        $providers = [
            'psalm-taint' => [$tools['psalm'], $version([PHP_BINARY, $tools['psalm'], '--version'], '/^Psalm (\d+\.\d+\.\d+)@/m')],
            'semgrep' => [$tools['semgrep'], $version([$tools['semgrep'], '--version'], '/^(\d+\.\d+\.\d+)$/m')],
        ];
        $entries = [];
        foreach ($providers as $id => [$path, $number]) {
            $entries[] = ['id' => $id, 'version' => $number, 'path' => $path, 'sha256' => hash_file('sha256', $path), 'timeout_ms' => 240_000, 'output_bytes' => 8_388_608];
        }
        $configuration = json_encode(['schema_version' => '1.0', 'required' => array_keys($providers), 'providers' => $entries], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $policy = '{"minimum_blocking_severity":"info","schema_version":"1.0"}';
        file_put_contents($sandbox . '/configuration.json', $configuration);
        file_put_contents($sandbox . '/policy.json', $policy);

        $started = hrtime(true);
        [$exit] = $run([
            PHP_BINARY, $launcher, '--no-docker', 'security:scan',
            '--config=' . $sandbox . '/configuration.json', '--config-sha256=' . hash('sha256', $configuration),
            '--policy=' . $sandbox . '/policy.json', '--policy-sha256=' . hash('sha256', $policy),
            '--revision=' . str_repeat('a', 40), '--source-sha256=' . str_repeat('b', 64), '--state=dirty',
            '--json=' . $sandbox . '/evidence.json', '--only=psalm-taint,semgrep',
        ], $project);
        $seconds = (hrtime(true) - $started) / 1e9;
        $evidence = is_file($sandbox . '/evidence.json') ? json_decode((string) file_get_contents($sandbox . '/evidence.json'), true, 32, JSON_THROW_ON_ERROR) : null;
        if (! in_array($exit, [0, 1], true) || ! is_array($evidence) || ! is_array($evidence['reports'] ?? null)) {
            throw new RuntimeException('The scan did not complete: exit code ' . $exit . '.');
        }
        $reported = [];
        foreach ($evidence['reports'] as $report) {
            if ('complete' !== $report['status']) {
                throw new RuntimeException('Provider not complete: ' . $report['provider']);
            }
            fwrite(STDOUT, sprintf("%s %s: %d finding(s)\n", $report['provider'], $report['version'], count($report['findings'])));
            foreach ($report['findings'] as $finding) {
                $reported[$report['provider']][$finding['subject'] . ':' . $finding['line']][] = $finding['rule'];
            }
        }
        fwrite(STDOUT, sprintf("Scan: %.1f s, largest process %.0f MiB.\n\n", $seconds, getrusage(1)['ru_maxrss'] / 1024));
    } finally {
        exec('rm -rf ' . escapeshellarg($sandbox));
    }

    // Comparison: per detector against its label, and both detectors together against the truth.
    $matrix = [];
    $count = static function (string $group, string $cell) use (&$matrix): void {
        $matrix[$group] ??= ['TP' => 0, 'FN' => 0, 'FP' => 0, 'TN' => 0];
        ++$matrix[$group][$cell];
    };
    foreach ($cases as $case) {
        $key = 'src/' . $case['file'] . '.php:' . $case['line'];
        $any = false;
        $shown = [];
        foreach (['psalm-taint', 'semgrep'] as $provider) {
            $rules = $reported[$provider][$key] ?? [];
            unset($reported[$provider][$key]);
            sort($rules);
            $expected = $case[$provider];
            sort($expected);
            if ($rules !== $expected) {
                ++$contradicted;
                fwrite(STDOUT, sprintf("CONTRADICTED by %s: %s::%s reports %s\n", $provider, $case['file'], $case['method'], [] === $rules ? 'nothing' : implode('+', $rules)));
            }
            $any = $any || [] !== $rules;
            $shown[] = $provider . '=' . ([] === $rules ? 'none' : implode('+', $rules));
        }
        $cell = 'vulnerable' === $case['truth'] ? ($any ? 'TP' : 'FN') : ($any ? 'FP' : 'TN');
        $count($case['file'], $cell);
        $count('All probes', $cell);
        fwrite(STDOUT, sprintf("%-10s %-2s %-17s %-48s %s\n", $case['truth'], $cell, $case['file'], $case['method'], implode(' ', $shown)));
    }
    foreach ($reported as $provider => $lines) {
        foreach ($lines as $key => $rules) {
            ++$contradicted;
            fwrite(STDOUT, sprintf("CONTRADICTED by %s: unlabeled line %s reports %s\n", $provider, $key, implode('+', $rules)));
        }
    }
    fwrite(STDOUT, PHP_EOL);
    foreach ($matrix as $group => $cells) {
        fwrite(STDOUT, sprintf("%-17s TP %2d  FN %2d  FP %2d  TN %2d\n", $group, $cells['TP'], $cells['FN'], $cells['FP'], $cells['TN']));
    }
    fwrite(STDOUT, sprintf("\n%d label(s) contradicted.\n", $contradicted));
    exit(0 === $contradicted ? 0 : 1);
})($argv);
