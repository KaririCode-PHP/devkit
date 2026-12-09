<?php

declare(strict_types=1);

/**
 * Real-tool regression of `kcode security:dast`: runs an actual OWASP ZAP release against the two disposable
 * applications of tests/Fixtures/security-dast, which this script serves on a loopback port with the PHP
 * built-in server. A second listener stands for another origin: its port extends the port of the target,
 * the applications link and redirect to it, and it must receive no request. Needs Linux, Java 17 or newer
 * and the pdo_sqlite extension; no request leaves the loopback interface. The pin is computed from the given
 * launcher, for this test only.
 *
 * Usage: php tests/security-dast-real.php --zap=<zap.sh> [--kcode=<launcher>] [--report=<directory>] [--java-home=<directory>]
 *
 * The launcher of ZAP is the zap.sh of an extracted release. The launcher of DevKit defaults to bin/kcode;
 * pass build/kcode.phar to test the PHAR. With --java-home one scan runs ZAP with that Java installation;
 * the others take java from /usr/bin or /bin. With --report the evidence JSON and SARIF of the runs and the
 * authorization document are kept in that directory for schema validation.
 */

(static function (array $argv): void {
    $options = [];
    foreach (array_slice($argv, 1) as $argument) {
        if (1 === preg_match('/\A--(zap|kcode|report|java-home)=(.+)\z/s', $argument, $match)) {
            $options[$match[1]] = $match[2];
        }
    }
    $zap = realpath($options['zap'] ?? '');
    $launcher = realpath($options['kcode'] ?? dirname(__DIR__) . '/bin/kcode');
    $jars = false === $zap ? [] : (array) glob(dirname($zap) . '/zap-*.jar');
    if ('Linux' !== PHP_OS_FAMILY || ! extension_loaded('pdo_sqlite') || false === $zap || false === $launcher || 1 !== count($jars)
        || 1 !== preg_match('~/zap-([0-9.]+)\.jar\z~', (string) $jars[0], $match) || count($options) !== count($argv) - 1) {
        fwrite(STDERR, "Usage: php tests/security-dast-real.php --zap=<zap.sh> [--kcode=<launcher>] [--report=<directory>] [--java-home=<directory>] (Linux, pdo_sqlite)\n");
        exit(2);
    }
    $version = $match[1];
    $digest = (string) hash_file('sha256', $zap);
    $fixtures = __DIR__ . '/Fixtures/security-dast';
    $sandbox = sys_get_temp_dir() . '/kcode-dast-real-' . bin2hex(random_bytes(8));
    foreach (['/home', '/out', '/project', '/tmp', '/vulnerable', '/safe'] as $directory) {
        if (! mkdir($sandbox . $directory, 0o700, true)) {
            throw new RuntimeException('Cannot create the sandbox.');
        }
    }
    $sandbox = (string) realpath($sandbox);
    file_put_contents($sandbox . '/project/composer.json', "{\"name\": \"kariricode/dast-regression\"}\n");
    // Stand-in for another origin: it records every request it receives.
    file_put_contents($sandbox . '/decoy.php', "<?php\nfile_put_contents((string) getenv('KCODE_DECOY_LOG'), \$_SERVER['REQUEST_METHOD'] . ' ' . \$_SERVER['REQUEST_URI'] . \"\\n\", FILE_APPEND);\n"
        . "echo '<!doctype html><html><head><title>Elsewhere</title></head><body><a href=\"/deeper\">deeper</a></body></html>';\n");

    $checks = 0;
    $check = static function (bool $condition, string $label) use (&$checks): void {
        if (! $condition) {
            throw new RuntimeException('Active scan real-tool regression failed: ' . $label);
        }
        ++$checks;
        fwrite(STDOUT, 'PASS ' . $label . PHP_EOL);
    };

    /** @return array<string, string> Entries of a txtar file, by name */
    $archive = static function (string $file): array {
        $entries = [];
        $name = null;
        foreach (explode("\n", (string) file_get_contents($file)) as $line) {
            if (1 === preg_match('/\A-- (.+) --\z/', $line, $match)) {
                $name = $match[1];
                $entries[$name] = '';
            } elseif (null !== $name) {
                $entries[$name] .= $line . "\n";
            }
        }
        // The last entry ends where the file ends: drop the line the split added after its final line break.
        if (null !== $name) {
            $entries[$name] = substr($entries[$name], 0, -1);
        }

        return $entries;
    };

    /** @return list<string> "subject rule" pairs labeled with the given word */
    $labels = static function (string $text, string $word): array {
        $pairs = [];
        foreach (array_filter(explode("\n", $text)) as $line) {
            $fields = explode(' ', $line);
            if (3 !== count($fields) || $word !== $fields[0]) {
                throw new RuntimeException('Invalid label: ' . $line);
            }
            $pairs[] = $fields[1] . ' ' . $fields[2];
        }

        return $pairs;
    };

    /**
     * Two free loopback ports, the second written as the first followed by one more digit: a scope that
     * took the target as a prefix would hold both.
     * @return array{int, int}
     */
    $ports = static function (): array {
        for ($attempt = 0; $attempt < 200; ++$attempt) {
            $port = random_int(2000, 6552);
            $longer = $port * 10 + random_int(0, 9);
            $first = @stream_socket_server('tcp://127.0.0.1:' . $port);
            $second = @stream_socket_server('tcp://127.0.0.1:' . $longer);
            foreach ([$first, $second] as $socket) {
                if (false !== $socket) {
                    fclose($socket);
                }
            }
            if (false !== $first && false !== $second) {
                return [$port, $longer];
            }
        }

        throw new RuntimeException('No pair of free loopback ports.');
    };

    /**
     * Serves a router script on a loopback port and waits until it answers.
     * @param array<string, string> $environment
     * @return resource
     */
    $serve = static function (int $port, string $router, array $environment, string $log) {
        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, $router],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes,
            dirname($router),
            $environment,
        );
        if (! is_resource($process)) {
            throw new RuntimeException('Cannot start a fixture server.');
        }
        for ($attempt = 0; $attempt < 100; ++$attempt) {
            $connection = @fsockopen('127.0.0.1', $port, $code, $message, 0.2);
            if (false !== $connection) {
                fclose($connection);

                return $process;
            }
            usleep(100_000);
        }
        proc_terminate($process, 9);

        throw new RuntimeException('A fixture server did not start.');
    };

    /** @param resource $process */
    $stop = static function ($process): void {
        proc_terminate($process);
        proc_close($process);
    };

    $count = static fn (string $file, string $needle): int => is_file($file) ? substr_count((string) file_get_contents($file), $needle) : 0;

    [$port, $other] = $ports();
    $origin = 'http://127.0.0.1:' . $port;
    $decoyLog = $sandbox . '/decoy-requests.log';
    $decoy = $serve($other, $sandbox . '/decoy.php', ['KCODE_DECOY_LOG' => $decoyLog], $sandbox . '/decoy-server.log');
    $application = null;
    $applicationLog = $sandbox . '/application-server.log';
    /** Replaces the application that listens on the target port. */
    $start = static function (string $name) use (&$application, $serve, $stop, $archive, $fixtures, $sandbox, $port, $other, $applicationLog): array {
        if (null !== $application) {
            $stop($application);
        }
        $entries = $archive($fixtures . '/' . $name . '.txtar');
        file_put_contents($sandbox . '/' . $name . '/index.php', $entries['index.php']);
        // Several workers: ZAP sends its requests in parallel.
        $application = $serve($port, $sandbox . '/' . $name . '/index.php', ['KCODE_FIXTURE_DECOY' => 'http://127.0.0.1:' . $other, 'PHP_CLI_SERVER_WORKERS' => '4'], $applicationLog);

        return $entries;
    };

    $document = static function (string $name, array $content) use ($sandbox): array {
        $file = $sandbox . '/' . $name . '.json';
        file_put_contents($file, json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return [$file, (string) hash_file('sha256', $file)];
    };
    [$authorization, $authorizationDigest] = $document('authorization', ['authorized_targets' => [$origin], 'schema_version' => '1.0']);

    $run = 0;
    /**
     * @param array<string, string|null> $overrides Option values to give instead of the real ones; null leaves the option out
     * @return array{exit: int, stdout: string, stderr: string, seconds: float, evidence: string, sarif: string, context: array<string, mixed>, findings: list<array<string, mixed>>, status: ?string, reasons: list<string>}
     */
    $scan = static function (string $severity, array $overrides = []) use (&$run, $launcher, $zap, $version, $digest, $origin, $authorization, $authorizationDigest, $document, $sandbox): array {
        [$policy, $policyDigest] = $document('policy-' . $severity, ['minimum_blocking_severity' => $severity, 'schema_version' => '1.0']);
        $json = $sandbox . '/out/' . ++$run . '-evidence.json';
        $sarif = $sandbox . '/out/' . $run . '.sarif';
        $values = array_replace([
            'target' => $origin, 'authorization' => $authorization, 'authorization-sha256' => $authorizationDigest,
            'zap' => $zap, 'zap-version' => $version, 'zap-sha256' => $digest,
            'policy' => $policy, 'policy-sha256' => $policyDigest, 'revision' => str_repeat('a', 40), 'state' => 'clean',
            'json' => $json, 'sarif' => $sarif,
        ], $overrides);
        $command = [PHP_BINARY, $launcher, '--no-docker', 'security:dast'];
        foreach ($values as $name => $value) {
            if (null !== $value) {
                $command[] = '--' . $name . '=' . $value;
            }
        }
        $started = hrtime(true);
        // The private directory of each run is created under this TMPDIR, where a leftover would be seen.
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $sandbox . '/project', ['PATH' => dirname(PHP_BINARY) . ':/usr/bin:/bin', 'HOME' => $sandbox . '/home', 'TMPDIR' => $sandbox . '/tmp']);
        if (! is_resource($process)) {
            throw new RuntimeException('Cannot start kcode.');
        }
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        $exit = proc_close($process);
        $seconds = (hrtime(true) - $started) / 1e9;
        $evidence = is_file($json) ? (string) file_get_contents($json) : '';
        $decoded = '' === $evidence ? [] : json_decode($evidence, true, 32, JSON_THROW_ON_ERROR);

        return [
            'exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr, 'seconds' => $seconds, 'evidence' => $evidence,
            'sarif' => is_file($sarif) ? (string) file_get_contents($sarif) : '', 'context' => $decoded['context'] ?? [],
            'findings' => $decoded['reports'][0]['findings'] ?? [], 'status' => $decoded['reports'][0]['status'] ?? null,
            'reasons' => $decoded['decision']['reasons'] ?? [],
        ];
    };

    /** @return int Processes whose command line names a private directory of a run */
    $survivors = static function () use ($sandbox): int {
        $found = 0;
        foreach ((array) glob('/proc/[0-9]*/cmdline') as $file) {
            $found += str_contains((string) @file_get_contents((string) $file), $sandbox . '/tmp/kcode-dast-') ? 1 : 0;
        }

        return $found;
    };
    $leftovers = static fn (): int => count((array) glob($sandbox . '/tmp/*'));

    fwrite(STDOUT, sprintf("ZAP %s (%s), target %s, other origin on port %d\n", $version, $digest, $origin, $other));
    $measured = [];

    try {
        fwrite(STDOUT, "\nApplication with weaknesses\n");
        $entries = $start('vulnerable');
        $expected = $labels($entries['EXPECTED'], 'vulnerable');
        $vulnerable = $scan('high');
        $measured['application with weaknesses'] = $vulnerable['seconds'];
        $reported = array_map(static fn (array $finding): string => $finding['subject'] . ' ' . $finding['rule'], $vulnerable['findings']);
        $check(1 === $vulnerable['exit'] && 'complete' === $vulnerable['status'], 'an application with weaknesses fails the scan, which completes');
        $check([] === array_diff($expected, $reported), sprintf('every labeled finding is reported (%d)', count($expected)));
        fwrite(STDOUT, sprintf("     findings %d, labeled %d, not labeled %d\n", count($reported), count($expected), count(array_diff($reported, $expected))));
        $severities = [];
        foreach ($vulnerable['findings'] as $finding) {
            $severities[$finding['subject'] . ' ' . $finding['rule']] = [$finding['severity'], $finding['category'], $finding['subject_kind'], $finding['cwe']];
        }
        $check(['high', 'other', 'control', 'CWE-79'] === $severities['GET:/search@q 40012'] && ['high', 'other', 'control', 'CWE-89'] === $severities['GET:/item@id 40018']
            && ['high', 'other', 'control', 'CWE-601'] === $severities['GET:/go@to 20019-1'] && ['low', 'other', 'control', 'CWE-1004'] === $severities['POST:/login@session 10010'], 'each finding carries the risk ZAP grades and its weakness');
        $blocking = count(array_filter($vulnerable['reasons'], static fn (string $reason): bool => str_starts_with($reason, 'blocking_finding:')));
        $check($blocking >= 3 && $blocking < count($vulnerable['findings']) && count($vulnerable['reasons']) === $blocking, 'the policy blocks from severity high: some findings block, some do not');
        $check(hash('sha256', $origin) === $vulnerable['context']['source_sha256']
            && str_starts_with($vulnerable['stdout'], 'Active scan of ' . $origin . "\n  Target SHA-256: " . hash('sha256', $origin) . "\n  Authorization SHA-256: " . $authorizationDigest . "\n"), 'the evidence is bound to the SHA-256 of the target origin');
        $check(hash('sha256', $vulnerable['evidence']) === (1 === preg_match('/^Evidence SHA-256: ([0-9a-f]{64})$/m', $vulnerable['stdout'], $match) ? $match[1] : ''), 'the printed evidence digest is the digest of the evidence file');
        $leaks = 0;
        foreach ([$vulnerable['stdout'], $vulnerable['stderr'], $vulnerable['evidence'], $vulnerable['sarif']] as $text) {
            // Titles, descriptions, attacks and links of the alerts stay in ZAP: none of these is a normalized field.
            $leaks += preg_match('~Cross Site Scripting|SQL Injection|External Redirect|HttpOnly|zaproxy\.org|owasp\.org|scrIpt|alert\(1\)|Automation plan|127\.0\.0\.1:' . $port . '/~', $text);
        }
        $check(0 === $leaks && '' !== $vulnerable['sarif'] && '' === $vulnerable['stderr'], 'no alert title, description, attack or link is in the summary, the evidence or the SARIF report');
        $connections = $count($applicationLog, ' Accepted');
        $check($connections > 100, sprintf('the application received the scan (%d connections)', $connections));
        $check(0 === $count($decoyLog, "\n"), 'the other origin, linked and redirected to, received no request');
        $check(0 === $leftovers() && 0 === $survivors(), 'the private directory of the run is removed and no process of it is left');

        fwrite(STDOUT, "\nSafe application\n");
        $entries = $start('safe');
        $unexpected = $labels($entries['EXPECTED'], 'safe');
        $safe = $scan('low', isset($options['java-home']) ? ['java-home' => $options['java-home']] : []);
        $measured['safe application'] = $safe['seconds'];
        $reported = array_map(static fn (array $finding): string => $finding['subject'] . ' ' . $finding['rule'], $safe['findings']);
        $check(0 === $safe['exit'] && 'complete' === $safe['status'] && [] === $safe['reasons'], 'the safe application passes under a policy that blocks from severity low' . (isset($options['java-home']) ? ', with the given Java installation' : ''));
        $check([] === array_intersect($unexpected, $reported), sprintf('no finding of the other application is reported (%d)', count($unexpected)));
        $check([] === array_diff(array_column($safe['findings'], 'severity'), ['info']), sprintf('no finding is graded above info (%d informational)', count($safe['findings'])));
        $check($count($applicationLog, ' Accepted') > $connections + 100 && 0 === $count($decoyLog, "\n"), 'the application received the scan, and the other origin no request');
        $connections = $count($applicationLog, ' Accepted');

        fwrite(STDOUT, "\nTargets that are refused before ZAP starts\n");
        $refused = [
            'no target' => [$scan('high', ['target' => null]), 'Invalid arguments; see kcode security:dast --help.'],
            'no authorization' => [$scan('high', ['authorization' => null, 'authorization-sha256' => null]), 'Invalid arguments; see kcode security:dast --help.'],
            'authorization file that does not exist' => [$scan('high', ['authorization' => $sandbox . '/missing.json']), 'The authorization was not admitted'],
            'authorization under another digest' => [$scan('high', ['authorization-sha256' => str_repeat('0', 64)]), 'The authorization was not admitted'],
            'target the authorization does not list' => [$scan('high', ['target' => 'http://127.0.0.1:' . $other]), 'The target is not authorized: the authorization document does not list it. Nothing was scanned.'],
            'target on another machine' => [$scan('high', ['target' => 'http://192.0.2.10:8080']), 'The target is not valid: give the origin of an application that listens on the loopback interface of this host'],
            'target given by name' => [$scan('high', ['target' => 'http://localhost:' . $port]), 'The target is not valid: give the origin of an application that listens on the loopback interface of this host'],
        ];
        foreach ($refused as $case => [$result, $message]) {
            $check(2 === $result['exit'] && '' === $result['stdout'] && '' === $result['evidence'] && str_contains($result['stderr'], $message) && $result['seconds'] < 5.0, $case . ': refused');
        }
        $check($count($applicationLog, ' Accepted') === $connections && 0 === $count($decoyLog, "\n") && 0 === $leftovers(), 'none of them sent a request or started ZAP');

        fwrite(STDOUT, "\nScans that cannot complete\n");
        $wrong = $scan('high', ['zap-sha256' => str_repeat('0', 64)]);
        $check(2 === $wrong['exit'] && 'unavailable' === $wrong['status'] && ['incomplete:zap-dast:unavailable'] === $wrong['reasons'], 'a launcher with another SHA-256 is not started');
        $mismatched = $scan('high', ['zap-version' => '2.17.1' === $version ? '2.17.2' : '2.17.1']);
        $check(2 === $mismatched['exit'] && '' === $mismatched['evidence'] && str_contains($mismatched['stderr'], 'The ZAP launcher must be the zap.sh of an extracted release of the declared version'), 'an installation that is not the declared release is refused');
        $old = $scan('high', ['zap-version' => '2.16.1']);
        $check(2 === $old['exit'] && '' === $old['evidence'] && str_contains($old['stderr'], 'Unsupported ZAP version'), 'a release outside the supported range is refused');
        $check($count($applicationLog, ' Accepted') === $connections, 'none of them sent a request');
        $slow = $scan('high', ['max-seconds' => '5']);
        $measured['scan over its time limit'] = $slow['seconds'];
        $check(2 === $slow['exit'] && 'timeout' === $slow['status'] && ['incomplete:zap-dast:timeout'] === $slow['reasons'] && $slow['seconds'] < 30.0
            && str_contains($slow['stdout'], 'ZAP exceeded the limit of 5 seconds and was stopped'), 'a scan over its time limit is stopped and reported as incomplete');
        $check(0 === $leftovers() && 0 === $survivors(), 'the stopped scan leaves no ZAP process and no private directory');
        $stop($application);
        $application = null;
        $closed = $scan('high');
        $measured['target that does not answer'] = $closed['seconds'];
        $check(2 === $closed['exit'] && 'error' === $closed['status'] && ['incomplete:zap-dast:error'] === $closed['reasons'] && [] === $closed['findings']
            && ! str_contains($closed['stdout'] . $closed['stderr'], 'refused') && ! str_contains($closed['stdout'] . $closed['stderr'], 'Automation plan'), 'a target where nothing listens is incomplete, without the tool message');
        $check(0 === $count($decoyLog, "\n") && 0 === $leftovers() && 0 === $survivors(), 'in every run the other origin received no request, and nothing is left behind');

        if (isset($options['report'])) {
            if (! is_dir($options['report']) && ! mkdir($options['report'], 0o700, true)) {
                throw new RuntimeException('Cannot create the report directory.');
            }
            foreach (['vulnerable' => $vulnerable, 'safe' => $safe, 'timeout' => $slow, 'no-answer' => $closed] as $name => $kept) {
                file_put_contents($options['report'] . '/' . $name . '-evidence.json', $kept['evidence']);
                file_put_contents($options['report'] . '/' . $name . '.sarif', $kept['sarif']);
            }
            copy($authorization, $options['report'] . '/authorization.json');
        }
    } finally {
        foreach ([$application, $decoy] as $process) {
            if (null !== $process) {
                $stop($process);
            }
        }
        exec('rm -rf ' . escapeshellarg($sandbox));
    }
    fwrite(STDOUT, "\nElapsed:");
    foreach ($measured as $name => $seconds) {
        fwrite(STDOUT, sprintf(' %s %.1f s;', $name, $seconds));
    }
    fwrite(STDOUT, sprintf("\nActive scan real-tool regression passed: %d checks, ZAP %s.\n", $checks, $version));
})($argv);
