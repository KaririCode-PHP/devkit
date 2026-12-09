<?php

declare(strict_types=1);

/**
 * Real-tool regression of `kcode security:image`: runs an actual Trivy executable on the images of
 * tests/Fixtures/security-image. Three are built here as image archives from the text fixtures; one is a
 * public image pinned by digest, read from its registry. Needs Linux and network access to the registry
 * and to the Trivy vulnerability database. No container engine is used. The pin is computed from the
 * given executable, for this test only.
 *
 * Usage: php tests/security-image-real.php --trivy=<file> --cache=<directory> [--kcode=<launcher>] [--report=<directory>]
 *
 * The cache is a directory only its owner can write; Trivy keeps its database there (about 2 GiB).
 * The launcher defaults to bin/kcode; pass build/kcode.phar to test the PHAR. With --report the evidence
 * JSON and SARIF of the runs are kept in that directory for schema validation.
 */

(static function (array $argv): void {
    $options = [];
    foreach (array_slice($argv, 1) as $argument) {
        if (1 === preg_match('/\A--(trivy|cache|kcode|report)=(.+)\z/s', $argument, $match)) {
            $options[$match[1]] = $match[2];
        }
    }
    $trivy = realpath($options['trivy'] ?? '');
    $cache = realpath($options['cache'] ?? '');
    $launcher = realpath($options['kcode'] ?? dirname(__DIR__) . '/bin/kcode');
    if ('Linux' !== PHP_OS_FAMILY || false === $trivy || false === $cache || false === $launcher || count($options) !== count($argv) - 1) {
        fwrite(STDERR, "Usage: php tests/security-image-real.php --trivy=<file> --cache=<directory> [--kcode=<launcher>] [--report=<directory>] (Linux)\n");
        exit(2);
    }
    $fixtures = __DIR__ . '/Fixtures/security-image';
    $sandbox = sys_get_temp_dir() . '/kcode-image-real-' . bin2hex(random_bytes(8));
    if (! mkdir($sandbox . '/home', 0o700, true) || ! mkdir($sandbox . '/out', 0o700) || ! mkdir($sandbox . '/project', 0o700)) {
        throw new RuntimeException('Cannot create the sandbox.');
    }
    $sandbox = (string) realpath($sandbox);
    file_put_contents($sandbox . '/project/composer.json', "{\"name\": \"kariricode/image-regression\"}\n");

    $checks = 0;
    $check = static function (bool $condition, string $label) use (&$checks): void {
        if (! $condition) {
            throw new RuntimeException('Image scan real-tool regression failed: ' . $label);
        }
        ++$checks;
        fwrite(STDOUT, 'PASS ' . $label . PHP_EOL);
    };

    $process = proc_open([$trivy, '--version'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $sandbox, ['PATH' => '/usr/bin:/bin', 'HOME' => $sandbox . '/home']);
    $output = is_resource($process) ? (string) stream_get_contents($pipes[1]) : '';
    if (! is_resource($process) || 0 !== proc_close($process) || 1 !== preg_match('/^Version: (\d+\.\d+\.\d+)$/m', $output, $match)) {
        throw new RuntimeException('Cannot read the Trivy version.');
    }
    $version = $match[1];
    $digest = (string) hash_file('sha256', $trivy);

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

    /** @return array{vulnerable: list<string>, safe: list<string>} "subject rule" pairs to report, and subjects without a finding */
    $labels = static function (string $text): array {
        $expected = ['vulnerable' => [], 'safe' => []];
        foreach (array_filter(explode("\n", $text)) as $line) {
            $fields = explode(' ', $line);
            if ('vulnerable' === $fields[0] && 3 === count($fields)) {
                $expected['vulnerable'][] = $fields[1] . ' ' . $fields[2];
            } elseif ('safe' === $fields[0] && 2 === count($fields)) {
                $expected['safe'][] = $fields[1];
            } else {
                throw new RuntimeException('Invalid label: ' . $line);
            }
        }

        return $expected;
    };

    /** One tar entry with fixed metadata, so the same files always give the same bytes. */
    $entry = static function (string $name, string $content, bool $directory): string {
        $header = str_pad($name, 100, "\0") . ($directory ? '0000755' : '0000644') . "\0" . "0000000\0" . "0000000\0"
            . sprintf('%011o', strlen($content)) . "\0" . sprintf('%011o', 0) . "\0" . '        ' . ($directory ? '5' : '0')
            . str_repeat("\0", 100) . "ustar\0" . '00' . str_repeat("\0", 247);
        $sum = array_sum(array_map(ord(...), str_split($header)));
        $header = substr_replace($header, sprintf('%06o', $sum) . "\0 ", 148, 8);

        return $header . $content . str_repeat("\0", (512 - strlen($content) % 512) % 512);
    };

    /** @param array<string, string> $files */
    $tar = static function (array $files) use ($entry): string {
        $entries = [];
        foreach ($files as $path => $content) {
            $parent = '';
            foreach (array_slice(explode('/', $path), 0, -1) as $part) {
                $parent .= $part . '/';
                $entries[$parent] = $entry($parent, '', true);
            }
            $entries[$path] = $entry($path, $content, false);
        }
        ksort($entries, SORT_STRING);

        return implode('', $entries) . str_repeat("\0", 1024);
    };

    /**
     * Writes a `docker save` archive of one layer.
     * @param array<string, string> $files
     * @return array{string, string} Archive path and the image ID, which is the SHA-256 of the image configuration
     */
    $image = static function (string $name, array $files) use ($tar, $sandbox): array {
        $layer = $tar($files);
        $diff = hash('sha256', $layer);
        $configuration = (string) json_encode([
            'architecture' => 'amd64', 'os' => 'linux', 'config' => new stdClass(), 'created' => '1970-01-01T00:00:00Z',
            'rootfs' => ['type' => 'layers', 'diff_ids' => ['sha256:' . $diff]],
            'history' => [['created' => '1970-01-01T00:00:00Z', 'created_by' => 'kcode security-image fixture']],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $id = hash('sha256', $configuration);
        $manifest = (string) json_encode([['Config' => $id . '.json', 'RepoTags' => ['kcode-fixture:' . $name], 'Layers' => [$diff . '/layer.tar']]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $path = $sandbox . '/' . $name . '.tar';
        file_put_contents($path, $tar([$id . '.json' => $configuration, $diff . '/layer.tar' => $layer, 'manifest.json' => $manifest]));

        return [$path, 'sha256:' . $id];
    };

    $policy = static function (string $severity) use ($sandbox): array {
        $file = $sandbox . '/policy-' . $severity . '.json';
        file_put_contents($file, json_encode(['minimum_blocking_severity' => $severity, 'schema_version' => '1.0'], JSON_THROW_ON_ERROR));

        return [$file, (string) hash_file('sha256', $file)];
    };

    $run = 0;
    /**
     * @param list<string> $selection
     * @param array<string, string> $overrides Option values to give instead of the real ones
     * @return array{exit: int, stdout: string, stderr: string, seconds: float, evidence: string, sarif: string, context: array<string, mixed>, findings: list<array<string, mixed>>, status: ?string, reasons: list<string>}
     */
    $scan = static function (array $selection, string $severity = 'high', array $overrides = []) use (&$run, $launcher, $trivy, $version, $digest, $cache, $policy, $sandbox): array {
        [$policyFile, $policyDigest] = $policy($severity);
        $json = $sandbox . '/out/' . ++$run . '-evidence.json';
        $sarif = $sandbox . '/out/' . $run . '.sarif';
        $values = array_replace([
            'trivy' => $trivy, 'trivy-version' => $version, 'trivy-sha256' => $digest, 'trivy-cache' => $cache,
            'policy' => $policyFile, 'policy-sha256' => $policyDigest, 'revision' => str_repeat('a', 40), 'state' => 'clean',
            'json' => $json, 'sarif' => $sarif,
        ], $overrides);
        $command = [PHP_BINARY, $launcher, '--no-docker', 'security:image', ...$selection];
        foreach ($values as $name => $value) {
            $command[] = '--' . $name . '=' . $value;
        }
        $started = hrtime(true);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $sandbox . '/project', ['PATH' => dirname(PHP_BINARY) . ':/usr/bin:/bin', 'HOME' => $sandbox . '/home']);
        if (! is_resource($process)) {
            throw new RuntimeException('Cannot start kcode.');
        }
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        $exit = proc_close($process);
        $seconds = (hrtime(true) - $started) / 1e9;
        $evidence = is_file($json) ? (string) file_get_contents($json) : '';
        $document = '' === $evidence ? [] : json_decode($evidence, true, 32, JSON_THROW_ON_ERROR);

        return [
            'exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr, 'seconds' => $seconds, 'evidence' => $evidence,
            'sarif' => is_file($sarif) ? (string) file_get_contents($sarif) : '', 'context' => $document['context'] ?? [],
            'findings' => $document['reports'][0]['findings'] ?? [], 'status' => $document['reports'][0]['status'] ?? null,
            'reasons' => $document['decision']['reasons'] ?? [],
        ];
    };

    /**
     * @param list<array<string, mixed>> $findings
     * @param array{vulnerable: list<string>, safe: list<string>} $expected
     * @return array{missed: list<string>, alarms: list<string>, unlabeled: list<string>}
     */
    $compare = static function (array $findings, array $expected): array {
        $reported = [];
        foreach ($findings as $finding) {
            $reported[] = $finding['subject'] . ' ' . $finding['rule'];
        }
        $alarms = [];
        $unlabeled = [];
        foreach (array_diff($reported, $expected['vulnerable']) as $pair) {
            in_array(explode(' ', $pair)[0], $expected['safe'], true) ? $alarms[] = $pair : $unlabeled[] = $pair;
        }

        return ['missed' => array_values(array_diff($expected['vulnerable'], $reported)), 'alarms' => $alarms, 'unlabeled' => $unlabeled];
    };

    fwrite(STDOUT, sprintf("Trivy %s (%s)\n", $version, $digest));
    $measured = [];

    fwrite(STDOUT, "\nImage archive with vulnerable packages\n");
    $entries = $archive($fixtures . '/vulnerable.txtar');
    $expected = $labels($entries['EXPECTED']);
    unset($entries['EXPECTED']);
    [$vulnerableArchive, $vulnerableId] = $image('vulnerable', $entries);
    $vulnerable = $scan(['--archive=' . $vulnerableArchive]);
    $measured['vulnerable archive'] = $vulnerable['seconds'];
    $result = $compare($vulnerable['findings'], $expected);
    $check(1 === $vulnerable['exit'] && 'complete' === $vulnerable['status'], 'a vulnerable image fails the scan, which completes');
    $check([] === $result['missed'], sprintf('every labeled vulnerability is reported (%d)', count($expected['vulnerable'])));
    $check([] === $result['alarms'], 'the package labeled safe has no finding');
    fwrite(STDOUT, sprintf("     findings %d, labeled %d, not labeled %d\n", count($vulnerable['findings']), count($expected['vulnerable']), count($result['unlabeled'])));
    $check(hash_file('sha256', $vulnerableArchive) === $vulnerable['context']['source_sha256']
        && str_starts_with($vulnerable['stdout'], 'Image archive, SHA-256 ' . hash_file('sha256', $vulnerableArchive) . "\n"), 'the evidence is bound to the SHA-256 of the archive');
    $check(str_contains($vulnerable['stdout'], "\n  Image ID: " . $vulnerableId . "\n"), 'the image ID Trivy reports is the one of the built image');
    $check(str_contains($vulnerable['stdout'], "\n  Operating system: alpine 3.10.2, end of service life\n")
        && str_contains($vulnerable['stdout'], "\n  Package inventories checked: alpine (os-pkgs), composer-vendor (lang-pkgs)\n"), 'the release and the package inventories are stated');
    $severities = array_column($vulnerable['findings'], 'severity', 'rule');
    $check('critical' === ($severities['CVE-2019-14697'] ?? null) && 'unknown' === ($severities['os-end-of-service-life'] ?? null), 'severities are the ones Trivy grades; the closed release is ungraded');
    $blocking = count(array_filter($vulnerable['reasons'], static fn (string $reason): bool => str_starts_with($reason, 'blocking_finding:')));
    $check($blocking > 0 && $blocking < count($vulnerable['findings']) && count($vulnerable['reasons']) === $blocking, 'the policy blocks from severity high: some findings block, some do not');
    $critical = $scan(['--archive=' . $vulnerableArchive], 'critical');
    $strict = count(array_filter($critical['reasons'], static fn (string $reason): bool => str_starts_with($reason, 'blocking_finding:')));
    $check(1 === $critical['exit'] && $strict > 0 && $strict < $blocking, 'a policy that blocks from critical blocks fewer findings');
    $leaks = 0;
    foreach ([$vulnerable['stdout'], $vulnerable['stderr'], $vulnerable['evidence'], $vulnerable['sarif']] as $text) {
        // Titles, descriptions and links of the advisories stay in Trivy: none of these words is a normalized field.
        $leaks += preg_match('~floating-point|PHPMailer|remote attackers|aquasec|alpinelinux\.org|nvd\.nist\.gov|github\.com~', $text);
    }
    $check(0 === $leaks && '' !== $vulnerable['sarif'], 'no advisory title, description or link is in the summary, the evidence or the SARIF report');
    $check(hash('sha256', $vulnerable['evidence']) === (1 === preg_match('/^Evidence SHA-256: ([0-9a-f]{64})$/m', $vulnerable['stdout'], $match) ? $match[1] : ''), 'the printed evidence digest is the digest of the evidence file');

    fwrite(STDOUT, "\nImage archive without a vulnerable package\n");
    $entries = $archive($fixtures . '/clean.txtar');
    $expected = $labels($entries['EXPECTED']);
    unset($entries['EXPECTED']);
    [$cleanArchive, $cleanId] = $image('clean', $entries);
    $clean = $scan(['--archive=' . $cleanArchive]);
    $measured['clean archive'] = $clean['seconds'];
    $check(0 === $clean['exit'] && 'complete' === $clean['status'] && [] === $clean['findings'] && [] === $clean['reasons'], 'a clean image passes with no finding');
    $check(str_contains($clean['stdout'], "\n  Image ID: " . $cleanId . "\n") && str_contains($clean['stdout'], "\n  Operating system: not detected\n")
        && str_contains($clean['stdout'], "\n  Package inventories checked: composer-vendor (lang-pkgs)\n"), 'the clean result names the inventory that was checked');

    fwrite(STDOUT, "\nImages that cannot be assessed\n");
    $entries = $archive($fixtures . '/no-inventory.txtar');
    unset($entries['EXPECTED']);
    [$bareArchive] = $image('no-inventory', $entries);
    $bare = $scan(['--archive=' . $bareArchive]);
    $check(2 === $bare['exit'] && 'error' === $bare['status'] && ['incomplete:trivy-image:error'] === $bare['reasons'], 'an image without a package inventory is incomplete, not clean');
    file_put_contents($sandbox . '/not-an-image.tar', "This file is not an image archive.\n");
    $garbage = $scan(['--archive=' . $sandbox . '/not-an-image.tar']);
    $check(2 === $garbage['exit'] && 'error' === $garbage['status'] && ! str_contains($garbage['stdout'] . $garbage['stderr'], 'unexpected EOF'), 'a file that is no image archive is incomplete, without the tool message');
    $missing = $scan(['--archive=' . $sandbox . '/missing.tar']);
    $check(2 === $missing['exit'] && '' === $missing['evidence'] && str_contains($missing['stderr'], 'The image archive must be an existing regular file'), 'a missing archive is refused before any scan');

    fwrite(STDOUT, "\nTrivy unavailable\n");
    $wrong = $scan(['--archive=' . $cleanArchive], 'high', ['trivy-sha256' => str_repeat('0', 64)]);
    $check(2 === $wrong['exit'] && 'unavailable' === $wrong['status'] && ['incomplete:trivy-image:unavailable'] === $wrong['reasons'], 'an executable with another SHA-256 is not started');
    $absent = $scan(['--archive=' . $cleanArchive], 'high', ['trivy' => $sandbox . '/no-trivy']);
    $check(2 === $absent['exit'] && 'unavailable' === $absent['status'] && str_contains($absent['stdout'], 'the Trivy executable was not admitted'), 'a missing executable is reported as unavailable');
    $old = $scan(['--archive=' . $cleanArchive], 'high', ['trivy-version' => '0.69.4']);
    $check(2 === $old['exit'] && '' === $old['evidence'] && str_contains($old['stderr'], 'Unsupported Trivy version'), 'a release outside the supported range is refused');
    $other = $scan(['--archive=' . $cleanArchive], 'high', ['trivy-version' => '0.71.1' === $version ? '0.71.2' : '0.71.1']);
    $check(2 === $other['exit'] && 'error' === $other['status'], 'an executable that is not the declared release is incomplete');

    fwrite(STDOUT, "\nRegistry reference pinned by digest\n");
    $entries = $archive($fixtures . '/registry.txtar');
    $reference = trim($entries['IMAGE']);
    $expected = $labels($entries['EXPECTED']);
    $registry = $scan(['--image=' . $reference]);
    $measured['registry reference'] = $registry['seconds'];
    $result = $compare($registry['findings'], $expected);
    $check(1 === $registry['exit'] && 'complete' === $registry['status'], 'the pinned public image is read from its registry and fails the scan');
    $check([] === $result['missed'], sprintf('every labeled vulnerability of the public image is reported (%d)', count($expected['vulnerable'])));
    fwrite(STDOUT, sprintf("     findings %d, labeled %d, not labeled %d\n", count($registry['findings']), count($expected['vulnerable']), count($result['unlabeled'])));
    $check(substr($reference, -64) === $registry['context']['source_sha256'] && str_starts_with($registry['stdout'], 'Image ' . $reference . "\n  Image ID: sha256:"), 'the evidence is bound to the digest of the reference');
    foreach (['php:8.4-cli', 'alpine', substr($reference, 0, (int) strpos($reference, '@')) . ':3.10.2@' . substr($reference, -71)] as $index => $invalid) {
        $refused = $scan(['--image=' . $invalid]);
        $check(2 === $refused['exit'] && '' === $refused['evidence'] && '' === $refused['stdout'] && str_contains($refused['stderr'], 'The image reference is not valid: select the image by digest'), 'a reference with a tag or without a digest is refused before any scan (' . ($index + 1) . ')');
    }
    $unknown = $scan(['--image=' . substr($reference, 0, -64) . str_repeat('0', 64)]);
    $check(2 === $unknown['exit'] && 'error' === $unknown['status'] && ! str_contains($unknown['stdout'] . $unknown['stderr'], 'MANIFEST'), 'a digest the registry does not hold is incomplete, without the tool message');
    $unreachable = $scan(['--image=registry.invalid/library/alpine@' . substr($reference, -71)]);
    $check(2 === $unreachable['exit'] && 'error' === $unreachable['status'], 'an unreachable registry is incomplete');


    if (isset($options['report'])) {
        if (! is_dir($options['report']) && ! mkdir($options['report'], 0o700, true)) {
            throw new RuntimeException('Cannot create the report directory.');
        }
        foreach (['vulnerable' => $vulnerable, 'clean' => $clean, 'no-inventory' => $bare, 'registry' => $registry] as $name => $kept) {
            file_put_contents($options['report'] . '/' . $name . '-evidence.json', $kept['evidence']);
            file_put_contents($options['report'] . '/' . $name . '.sarif', $kept['sarif']);
        }
    }
    exec('rm -rf ' . escapeshellarg($sandbox));
    fwrite(STDOUT, "\nElapsed:");
    foreach ($measured as $name => $seconds) {
        fwrite(STDOUT, sprintf(' %s %.1f s;', $name, $seconds));
    }
    fwrite(STDOUT, sprintf("\nImage scan real-tool regression passed: %d checks, Trivy %s.\n", $checks, $version));
})($argv);
