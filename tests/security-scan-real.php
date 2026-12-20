<?php

declare(strict_types=1);

/**
 * Real-tool regression of `kcode security:scan`: runs actual Composer, Psalm, Gitleaks and Semgrep
 * executables on the labeled corpus in tests/Fixtures/security-corpus (PHP sources and configuration
 * files), with the reference locks of tests/Fixtures/composer-audit. Needs Linux, network access to
 * packagist.org and `composer install` in this repository. Pins are computed from the given executables,
 * for this test only.
 *
 * Usage: php tests/security-scan-real.php --composer=<file> --psalm=<file> --gitleaks=<file> --semgrep=<file>
 *            [--kcode=<launcher>] [--report=<directory>]
 *
 * The launcher defaults to bin/kcode; pass build/kcode.phar to test the PHAR. With --report the evidence
 * JSON and SARIF of the two full runs are kept in that directory for schema validation.
 *
 * Secret-shaped values are derived at run time and never stored in this repository.
 */

(static function (array $argv): void {
    $options = [];
    foreach (array_slice($argv, 1) as $argument) {
        if (1 === preg_match('/\A--(composer|psalm|gitleaks|semgrep|kcode|report)=(.+)\z/s', $argument, $match)) {
            $options[$match[1]] = $match[2];
        }
    }
    $tools = [];
    foreach (['composer', 'psalm', 'gitleaks', 'semgrep'] as $name) {
        $tools[$name] = realpath($options[$name] ?? '');
    }
    $launcher = realpath($options['kcode'] ?? __DIR__ . '/../bin/kcode');
    if ('Linux' !== PHP_OS_FAMILY || in_array(false, $tools, true) || false === $launcher || count($options) !== count($argv) - 1) {
        fwrite(STDERR, "Usage: php tests/security-scan-real.php --composer=<file> --psalm=<file> --gitleaks=<file> --semgrep=<file> [--kcode=<launcher>] [--report=<directory>] (Linux)\n");
        exit(2);
    }
    $corpus = __DIR__ . '/Fixtures/security-corpus';
    $locks = __DIR__ . '/Fixtures/composer-audit';
    $sandbox = sys_get_temp_dir() . '/kcode-scan-real-' . bin2hex(random_bytes(8));
    if (! mkdir($sandbox . '/home', 0o700, true) || ! mkdir($sandbox . '/out', 0o700)) {
        throw new RuntimeException('Cannot create the sandbox.');
    }
    $sandbox = (string) realpath($sandbox);

    $checks = 0;
    $check = static function (bool $condition, string $label) use (&$checks): void {
        if (! $condition) {
            throw new RuntimeException('Security scan real-tool regression failed: ' . $label);
        }
        ++$checks;
        fwrite(STDOUT, 'PASS ' . $label . PHP_EOL);
    };

    /** @param list<string> $command */
    $version = static function (array $command, string $pattern) use ($sandbox): string {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $sandbox, ['PATH' => dirname(PHP_BINARY) . ':/usr/bin:/bin', 'HOME' => $sandbox . '/home']);
        $output = is_resource($process) ? stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]) : '';
        if (! is_resource($process) || 0 !== proc_close($process) || 1 !== preg_match($pattern, $output, $match)) {
            throw new RuntimeException('Cannot read a tool version: ' . basename($command[count($command) - 2]));
        }

        return $match[1];
    };
    $versions = [
        'composer' => $version([PHP_BINARY, $tools['composer'], '--version', '--no-ansi'], '/^Composer version (\d+\.\d+\.\d+)\b/m'),
        'psalm' => $version([PHP_BINARY, $tools['psalm'], '--version'], '/^Psalm (\d+\.\d+\.\d+)@/m'),
        'gitleaks' => $version([$tools['gitleaks'], 'version'], '/^v?(\d+\.\d+\.\d+)$/m'),
        'semgrep' => $version([$tools['semgrep'], '--version'], '/^(\d+\.\d+\.\d+)$/m'),
    ];
    $providers = ['composer-audit' => 'composer', 'composer-audit-toolchain' => 'composer', 'gitleaks' => 'gitleaks', 'psalm-taint' => 'psalm', 'semgrep' => 'semgrep', 'semgrep-config' => 'semgrep'];

    /**
     * @param array<string, string> $digests Digest to declare instead of the real one, by provider id
     * @param list<string> $required
     * @return array{string, string} Configuration file and its SHA-256
     */
    $configuration = static function (array $digests = [], ?array $required = null) use ($providers, $tools, $versions, $sandbox): array {
        $entries = [];
        foreach ($providers as $id => $tool) {
            $entries[] = [
                'id' => $id, 'version' => $versions[$tool], 'path' => $tools[$tool],
                'sha256' => $digests[$id] ?? hash_file('sha256', $tools[$tool]), 'timeout_ms' => 240_000, 'output_bytes' => 8_388_608,
            ];
        }
        $bytes = json_encode(['schema_version' => '1.0', 'required' => $required ?? array_keys($providers), 'providers' => $entries], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $file = $sandbox . '/configuration-' . substr(hash('sha256', $bytes), 0, 12) . '.json';
        file_put_contents($file, $bytes);

        return [$file, hash('sha256', $bytes)];
    };
    $policy = static function (string $severity) use ($sandbox): array {
        $bytes = json_encode(['minimum_blocking_severity' => $severity, 'schema_version' => '1.0'], JSON_THROW_ON_ERROR);
        file_put_contents($sandbox . '/policy-' . $severity . '.json', $bytes);

        return [$sandbox . '/policy-' . $severity . '.json', hash('sha256', $bytes)];
    };

    // Deterministic, nonfunctional values with the shape and entropy of real credentials.
    $derive = static function (string $seed, string $alphabet, int $length): string {
        $value = '';
        for ($block = 0; strlen($value) < $length; ++$block) {
            foreach (str_split(hash('sha256', $seed . ':' . $block, true)) as $byte) {
                $value .= $alphabet[ord($byte) % strlen($alphabet)];
            }
        }

        return substr($value, 0, $length);
    };
    $alphanumeric = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $secrets = [
        'aws' => 'AKIA' . $derive('aws', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', 16),
        'github' => 'ghp_' . $derive('github', $alphanumeric, 36),
        'github-test' => 'ghp_' . $derive('github-test', $alphanumeric, 36),
        'github-split' => $derive('github-split', $alphanumeric, 36),
        'github-outside' => 'ghp_' . $derive('github-outside', $alphanumeric, 36),
        'database' => $derive('database', $alphanumeric, 28),
        'private-key' => chunk_split(base64_encode(hash('sha512', 'private-key', true) . hash('sha512', 'private-key-2', true) . hash('sha512', 'private-key-3', true)), 64, "\n"),
    ];

    /**
     * Files of a corpus project that are written, not copied: path, content, the lines a secret scanner must
     * report and the number of labeled values it must not report. In the clean corpus those are harmless
     * lookalikes; in the vulnerable corpus they are real credentials the scan is known to miss.
     * @return list<array{string, string, array<int, string>, int}>
     */
    $planted = static function (string $variant) use ($secrets): array {
        if ('clean' === $variant) {
            return [
                ['src/Settings.php', "<?php\n\nreturn ['aws_key' => getenv('AWS_ACCESS_KEY_ID'), 'region' => 'eu-west-1'];\n", [], 1],
                // An environment reference, a placeholder and the access key of the AWS documentation.
                ['config/app.env', "APP_ENV=prod\nGITHUB_TOKEN=\${GITHUB_TOKEN}\nDB_PASSWORD=changeme\nAWS_ACCESS_KEY_ID=" . 'AKIA' . 'IOSFODNN7' . "EXAMPLE\n", [], 3],
                ['config/checksums.php', "<?php\n\nreturn ['sha256' => '" . hash('sha256', 'release') . "', 'id' => '550e8400-e29b-41d4-a716-446655440000'];\n", [], 2],
                ['config/public.pem', "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hash('sha512', 'public', true)), 64, "\n") . "-----END PUBLIC KEY-----\n", [], 1],
            ];
        }

        return [
            ['src/Settings.php', "<?php\n\nreturn ['aws_key' => '{$secrets['aws']}', 'region' => 'eu-west-1'];\n", [3 => 'aws-access-token'], 0],
            ['config/app.env', "APP_ENV=prod\nGITHUB_TOKEN={$secrets['github']}\nDB_PASSWORD={$secrets['database']}\n", [2 => 'github-pat', 3 => 'generic-api-key'], 0],
            // The armor line is assembled here so no scanner reads this file as a key.
            ['config/deploy.pem', '-----BEGIN RSA ' . "PRIVATE KEY-----\n{$secrets['private-key']}-----END RSA " . "PRIVATE KEY-----\n", [1 => 'private-key'], 0],
            // A `gitleaks:allow` comment does not hide a secret from this scan.
            ['tests/ClientTest.php', "<?php\n\n\$client = new Client('{$secrets['github-test']}'); // gitleaks:allow\n", [3 => 'github-pat'], 0],
            // Known blind spots: a weak password and a credential split across two literals.
            ['config/legacy.php', "<?php\n\nreturn ['user' => 'admin', 'password' => 'winter2024'];\n", [], 1],
            ['src/Split.php', "<?php\n\n\$prefix = 'ghp_';\n\$value = \$prefix . '{$secrets['github-split']}';\n", [], 1],
            // Outside the scan scope, so not counted: dependencies, DevKit working files, Node modules and the Git directory.
            ['vendor/acme/library/leak.php', "<?php\n\n\$token = '{$secrets['github-outside']}';\n", [], 0],
            ['.kcode/vendor/acme/tool/leak.php', "<?php\n\n\$token = '{$secrets['github-outside']}';\n", [], 0],
            ['node_modules/module/leak.js', "const token = '{$secrets['github-outside']}';\n", [], 0],
            ['.git/leak', "token = {$secrets['github-outside']}\n", [], 0],
            // Unsafe configuration in the same places is outside the configuration scope: a finding there has no label and fails the comparison.
            ['vendor/acme/library/Dockerfile', "FROM php:latest\nUSER root\n", [], 0],
            ['.kcode/vendor/acme/tool/php.ini', "allow_url_include = On\n", [], 0],
            ['node_modules/module/Dockerfile', "FROM node\nRUN curl -fsSL https://example.test/install.sh | sh\n", [], 0],
            ['.git/php.ini', "display_errors = On\n", [], 0],
        ];
    };

    /** @return array<string, list<string>> Lines by path of a txtar fixture: a line `-- <path> --` starts a file */
    $archive = static function (string $file): array {
        $files = [];
        $current = null;
        foreach (explode("\n", rtrim((string) file_get_contents($file), "\n")) as $line) {
            if (1 === preg_match('/\A-- (\S+) --\z/', $line, $match)) {
                $current = $match[1];
                $files[$current] = [];
            } elseif (null !== $current) {
                $files[$current][] = $line;
            }
        }
        if ([] === $files) {
            throw new RuntimeException('Empty or missing fixture: ' . $file);
        }

        return $files;
    };

    /** @return array{string, array<string, array<string, array<int, array{string, list<string>}>>>, array<string, array<int, string>>, int} Project root, labels by detector/file/line, secret lines by file, labeled values a secret scan must not report */
    $build = static function (string $variant, string $projectLock, string $toolchainLock) use ($corpus, $locks, $sandbox, $tools, $planted, $archive): array {
        $root = $sandbox . '/' . $variant . '-' . bin2hex(random_bytes(4));
        mkdir($root . '/src', 0o700, true);
        mkdir($root . '/.kcode', 0o700);
        $labels = [];
        foreach ((array) glob($corpus . '/' . $variant . '/src/*.phps') as $source) {
            $file = 'src/' . basename((string) $source, '.phps') . '.php';
            copy((string) $source, $root . '/' . $file);
            foreach ((array) file((string) $source) as $index => $line) {
                if (1 !== preg_match('~// corpus: (vulnerable|safe)((?: [a-z-]+=[A-Za-z0-9.+_-]+)+)\s*\z~', (string) $line, $match)) {
                    if (str_contains((string) $line, '// corpus:')) {
                        throw new RuntimeException('Malformed corpus label in ' . $file . ':' . ($index + 1));
                    }

                    continue;
                }
                foreach (explode(' ', trim($match[2])) as $expectation) {
                    [$detector, $outcome] = explode('=', $expectation);
                    $rules = 'none' === $outcome ? [] : explode('+', $outcome);
                    sort($rules, SORT_STRING);
                    $labels[$detector][$file][$index + 1] = [$match[1], $rules];
                }
            }
        }
        // Configuration files: a labeled comment describes the line after it.
        foreach ($archive($corpus . '/' . $variant . '/config.txtar') as $file => $lines) {
            if (! is_dir(dirname($root . '/' . $file))) {
                mkdir(dirname($root . '/' . $file), 0o700, true);
            }
            file_put_contents($root . '/' . $file, implode("\n", $lines) . "\n");
            foreach ($lines as $index => $line) {
                if (1 !== preg_match('~\A\s*[#;] corpus: (vulnerable|safe) semgrep-config=([A-Za-z0-9._-]+)\z~', $line, $match)) {
                    if (str_contains($line, 'corpus:')) {
                        throw new RuntimeException('Malformed corpus label in ' . $file . ':' . ($index + 1));
                    }

                    continue;
                }
                $labels['semgrep-config'][$file][$index + 2] = [$match[1], 'none' === $match[2] ? [] : [$match[2]]];
            }
        }
        $manifest = json_decode((string) file_get_contents($locks . '/' . $projectLock . '/manifest.json'), false, 16, JSON_THROW_ON_ERROR);
        $manifest->autoload = ['psr-4' => ['Corpus\\' => 'src/']];
        // The manifest is a configuration file as well: its transport and plugin settings are labeled by key.
        $manifest->config = 'clean' === $variant
            ? ['secure-http' => true, 'allow-plugins' => ['acme/installer' => true]]
            : ['secure-http' => false, 'allow-plugins' => true];
        $json = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        file_put_contents($root . '/composer.json', $json);
        foreach (explode("\n", $json) as $index => $line) {
            foreach (['"secure-http"' => 'kcode.config.composer.insecure-transport', '"allow-plugins"' => 'kcode.config.composer.all-plugins-allowed'] as $key => $rule) {
                if (str_contains($line, $key)) {
                    $labels['semgrep-config']['composer.json'][$index + 1] = 'clean' === $variant ? ['safe', []] : ['vulnerable', [$rule]];
                }
            }
        }
        copy($locks . '/' . $projectLock . '/lock.json', $root . '/composer.lock');
        copy($locks . '/' . $toolchainLock . '/manifest.json', $root . '/.kcode/composer.json');
        copy($locks . '/' . $toolchainLock . '/lock.json', $root . '/.kcode/composer.lock');
        $secretLines = [];
        $unreported = 0;
        foreach ($planted($variant) as [$file, $content, $lines, $silent]) {
            if (! is_dir(dirname($root . '/' . $file))) {
                mkdir(dirname($root . '/' . $file), 0o700, true);
            }
            file_put_contents($root . '/' . $file, $content);
            $secretLines[$file] = $lines;
            $unreported += $silent;
        }
        // Psalm needs the project autoloader; nothing is downloaded or installed.
        $process = proc_open(
            [PHP_BINARY, $tools['composer'], 'dump-autoload', '--no-interaction', '--no-plugins', '--no-scripts', '--quiet'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            $root,
            ['PATH' => dirname(PHP_BINARY) . ':/usr/bin:/bin', 'HOME' => $sandbox . '/home', 'COMPOSER_HOME' => $sandbox . '/home/composer'],
        );
        if (! is_resource($process) || 0 !== proc_close($process) || ! is_file($root . '/vendor/autoload.php')) {
            throw new RuntimeException('Cannot generate the corpus autoloader.');
        }

        return [$root, $labels, $secretLines, $unreported];
    };

    $run = 0;
    /**
     * @param list<string> $extra
     * @param array{string, string}|null $owner Configuration file and digest; every provider required by default
     * @return array{exit: int, stdout: string, stderr: string, seconds: float, evidence: string, sarif: string, reports: array<string, array{status: string, findings: list<array<string, mixed>>}>, reasons: list<string>}
     */
    $scan = static function (string $project, array $extra = [], ?array $owner = null, string $severity = 'high') use (&$run, $launcher, $configuration, $policy, $sandbox): array {
        [$config, $configDigest] = $owner ?? $configuration();
        [$policyFile, $policyDigest] = $policy($severity);
        $json = $sandbox . '/out/' . ++$run . '.json';
        $sarif = $sandbox . '/out/' . $run . '.sarif';
        $command = [
            PHP_BINARY, $launcher, '--no-docker', 'security:scan',
            '--config=' . $config, '--config-sha256=' . $configDigest, '--policy=' . $policyFile, '--policy-sha256=' . $policyDigest,
            '--revision=' . str_repeat('a', 40), '--source-sha256=' . hash_file('sha256', $project . '/composer.lock'), '--state=dirty',
            '--json=' . $json, '--sarif=' . $sarif, ...$extra,
        ];
        $started = hrtime(true);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $project);
        if (! is_resource($process)) {
            throw new RuntimeException('Cannot start kcode.');
        }
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        $exit = proc_close($process);
        $seconds = (hrtime(true) - $started) / 1e9;
        $evidence = is_file($json) ? (string) file_get_contents($json) : '';
        $document = '' === $evidence ? [] : json_decode($evidence, true, 32, JSON_THROW_ON_ERROR);
        $reports = [];
        foreach ($document['reports'] ?? [] as $report) {
            $reports[$report['provider']] = ['status' => $report['status'], 'findings' => $report['findings']];
        }

        return [
            'exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr, 'seconds' => $seconds, 'evidence' => $evidence,
            'sarif' => is_file($sarif) ? (string) file_get_contents($sarif) : '', 'reports' => $reports,
            'reasons' => $document['decision']['reasons'] ?? [],
        ];
    };

    /**
     * Findings of one source detector as rules by file and line.
     * @param list<array<string, mixed>> $findings
     * @return array<string, array<int, list<string>>>
     */
    $located = static function (array $findings): array {
        $byLine = [];
        foreach ($findings as $finding) {
            $byLine[$finding['subject']][$finding['line']][] = $finding['rule'];
        }
        foreach ($byLine as $file => $lines) {
            foreach ($lines as $line => $rules) {
                $rules = array_values(array_unique($rules));
                sort($rules, SORT_STRING);
                $byLine[$file][$line] = $rules;
            }
            ksort($byLine[$file]);
        }
        ksort($byLine);

        return $byLine;
    };

    $matrix = [];
    $count = static function (string $detector, string $cell, int $number = 1) use (&$matrix): void {
        $matrix[$detector] ??= ['TP' => 0, 'FP' => 0, 'FN' => 0, 'TN' => 0];
        $matrix[$detector][$cell] += $number;
    };
    /**
     * Compares what a detector reported with the corpus labels and counts each labeled line.
     * @param array<string, array<int, array{string, list<string>}>> $labels
     * @param array<string, array<int, list<string>>> $observed
     * @return list<string> Differences; empty when the detector behaved as labeled
     */
    $compare = static function (string $detector, array $labels, array $observed) use ($count): array {
        $differences = [];
        foreach ($labels as $file => $lines) {
            foreach ($lines as $line => [$truth, $rules]) {
                $reported = $observed[$file][$line] ?? [];
                if ($reported !== $rules) {
                    $differences[] = sprintf('%s %s:%d expected [%s], reported [%s]', $detector, $file, $line, implode('+', $rules), implode('+', $reported));
                }
                $count($detector, match (true) {
                    'vulnerable' === $truth && [] !== $rules => 'TP',
                    'vulnerable' === $truth => 'FN',
                    [] !== $rules => 'FP',
                    default => 'TN',
                });
                unset($observed[$file][$line]);
            }
        }
        foreach ($observed as $file => $lines) {
            foreach ($lines as $line => $rules) {
                $differences[] = sprintf('%s %s:%d is not labeled, reported [%s]', $detector, $file, $line, implode('+', $rules));
            }
        }

        return $differences;
    };

    $timings = [];
    $started = hrtime(true);

    try {
        // ── Vulnerable corpus: every provider, policy blocking from "high". ──
        [$vulnerable, $labels, $secretLines, $missedSecrets] = $build('vulnerable', 'mixed', 'vulnerable');
        $full = $scan($vulnerable);
        $timings['all providers, vulnerable corpus'] = $full['seconds'];
        $check(1 === $full['exit'], 'vulnerable corpus exits 1: every provider completed and findings block');
        $check('' === $full['stderr'], 'a failed gate writes nothing to the error stream');
        $check(array_keys($providers) === array_keys($full['reports']) && ['complete'] === array_values(array_unique(array_column($full['reports'], 'status'))), 'six providers report a complete scan');
        foreach (['psalm-taint', 'semgrep', 'semgrep-config'] as $detector) {
            $differences = $compare($detector, $labels[$detector], $located($full['reports'][$detector]['findings']));
            $check([] === $differences, $detector . ' reports exactly the labeled lines of the vulnerable corpus' . ([] === $differences ? '' : ":\n  " . implode("\n  ", $differences)));
        }
        $expectedSecrets = array_filter($secretLines);
        ksort($expectedSecrets);
        $reportedSecrets = array_map(static fn(array $lines): array => array_map(static fn(array $rules): string => implode('+', $rules), $lines), $located($full['reports']['gitleaks']['findings']));
        $check($expectedSecrets === $reportedSecrets, 'gitleaks reports exactly the planted secrets in scope' . ($expectedSecrets === $reportedSecrets ? '' : ': ' . json_encode($reportedSecrets)));
        $count('gitleaks', 'TP', count($expectedSecrets, COUNT_RECURSIVE) - count($expectedSecrets));
        $count('gitleaks', 'FN', $missedSecrets);
        $exported = $full['stdout'] . $full['stderr'] . $full['evidence'] . $full['sarif'];
        $leaked = array_filter($secrets, static fn(string $secret): bool => str_contains($exported, trim(strtok($secret, "\n") ?: $secret)));
        $check([] === $leaked, 'no planted secret appears in the summary, the evidence or the SARIF report');
        $check(! str_contains($exported, 'Detected tainted') && ! str_contains($exported, 'TLS certificate') && ! str_contains($exported, 'taint_trace') && ! str_contains($exported, 'snippet'), 'no tool message, snippet or trace is exported');

        /** @param list<array<string, mixed>> $findings */
        $packages = static function (array $findings): array {
            $rules = [];
            foreach ($findings as $finding) {
                $rules[$finding['subject']][] = $finding['rule'];
            }
            ksort($rules);

            return $rules;
        };
        $project = $packages($full['reports']['composer-audit']['findings']);
        $check(['erusev/parsedown', 'fzaninotto/faker'] === array_keys($project) && in_array('PKSA-x5pn-v2gj-rt1g', $project['erusev/parsedown'], true)
            && ['composer-abandoned'] === $project['fzaninotto/faker'], 'composer-audit reports the vulnerable and the abandoned package of the project lock');
        $toolchain = $packages($full['reports']['composer-audit-toolchain']['findings']);
        $check(['erusev/parsedown', 'paragonie/random_compat'] === array_keys($toolchain), 'composer-audit-toolchain reports the two vulnerable packages of the toolchain lock');
        $check([] === array_diff(array_column($full['reports']['composer-audit']['findings'], 'provider'), ['composer-audit'])
            && [] === array_diff(array_column($full['reports']['composer-audit-toolchain']['findings'], 'provider'), ['composer-audit-toolchain']), 'project and toolchain findings stay in separate providers');
        $count('composer-audit', 'TP', 2);
        $count('composer-audit-toolchain', 'TP', 2);

        $check(hash('sha256', $full['evidence']) === (1 === preg_match('/^Evidence SHA-256: ([0-9a-f]{64})$/m', $full['stdout'], $match) ? $match[1] : ''), 'the summary states the SHA-256 of the evidence file');
        $check(str_contains($full['stdout'], 'Result: failed.') && 1 === preg_match('/^  BLOCK  psalm-taint: TaintedSql in src\/Taint\.php:\d+ \(severity unknown\)$/m', $full['stdout'])
            && 1 === preg_match('/^  allow  semgrep: kcode\.php\.sql-built-by-concatenation in src\/Taint\.php:\d+ \(severity medium, CWE-89\)$/m', $full['stdout']), 'the summary lists findings with the policy outcome of each');
        $sarif = json_decode($full['sarif'], true, 64, JSON_THROW_ON_ERROR);
        $check('2.1.0' === $sarif['version'] && array_keys($providers) === array_column(array_column(array_column($sarif['runs'], 'tool'), 'driver'), 'name')
            && array_sum(array_map(static fn(array $run): int => count($run['results']), $sarif['runs'])) === array_sum(array_map(static fn(array $report): int => count($report['findings']), $full['reports'])), 'the SARIF report has one run per provider and one result per finding');

        // ── Clean corpus: safe counterparts, clean locks, credential lookalikes. ──
        [$clean, $cleanLabels, , $lookalikes] = $build('clean', 'clean', 'clean');
        $passed = $scan($clean);
        $timings['all providers, clean corpus'] = $passed['seconds'];
        $check(0 === $passed['exit'] && '' === $passed['stderr'] && str_contains($passed['stdout'], 'Result: passed.'), 'clean corpus passes with exit 0');
        $check(array_keys($providers) === array_keys($passed['reports']) && [] === array_merge(...array_values(array_column($passed['reports'], 'findings')))
            && ['complete'] === array_values(array_unique(array_column($passed['reports'], 'status'))), 'six providers complete without a finding on the clean corpus');
        foreach (['psalm-taint', 'semgrep', 'semgrep-config'] as $detector) {
            $check([] === $compare($detector, $cleanLabels[$detector], []), $detector . ' reports none of the labeled safe lines');
        }
        $count('gitleaks', 'TN', $lookalikes);
        $count('composer-audit', 'TN', 1);
        $count('composer-audit-toolchain', 'TN', 1);
        if (isset($options['report'])) {
            if (! is_dir($options['report']) && ! mkdir($options['report'], 0o755, true)) {
                throw new RuntimeException('Cannot create the report directory.');
            }
            file_put_contents($options['report'] . '/vulnerable-evidence.json', $full['evidence']);
            file_put_contents($options['report'] . '/vulnerable.sarif', $full['sarif']);
            file_put_contents($options['report'] . '/clean-evidence.json', $passed['evidence']);
            file_put_contents($options['report'] . '/clean.sarif', $passed['sarif']);
        }

        // ── Policy: the owner threshold decides which graded findings block. ──
        $strict = $scan($vulnerable, ['--only=semgrep'], $configuration([], ['semgrep']), 'info');
        $lenient = $scan($vulnerable, ['--only=semgrep'], $configuration([], ['semgrep']), 'critical');
        $check(1 === $strict['exit'] && count($strict['reasons']) === count($strict['reports']['semgrep']['findings']), 'policy "info" blocks every graded finding');
        $check(0 === $lenient['exit'] && [] !== $lenient['reports']['semgrep']['findings'], 'policy "critical" reports high and medium findings without blocking');

        // ── Selection: one provider at a time; a required provider left out is not a pass. ──
        foreach (array_keys($providers) as $id) {
            $single = $scan($clean, ['--only=' . $id]);
            $timings[$id . ' alone, clean corpus'] = $single['seconds'];
            $missing = array_map(static fn(string $other): string => 'missing:' . $other, array_values(array_diff(array_keys($providers), [$id])));
            $check(2 === $single['exit'] && [$id] === array_keys($single['reports']) && 'complete' === $single['reports'][$id]['status'] && $missing === $single['reasons']
                && str_contains($single['stdout'], 'Result: incomplete.'), '--only=' . $id . ' runs that provider alone and is incomplete without the other required ones');
        }
        $optional = $configuration([], ['composer-audit']);
        $selected = $scan($clean, ['--only=composer-audit'], $optional);
        $check(0 === $selected['exit'] && ['composer-audit'] === array_keys($selected['reports']), '--only passes when every required provider is selected');

        // Exercise the default detector with an actual recipe field and a second, synthetic credential.
        $recipe = 'config/packages/rest-api.php';
        $template = hash('sha256', 'published recipe test bytes');
        $leaked = hash('sha256', 'nonfunctional credential in the same file');
        $lock = ['kariricode/rest-api' => ['version' => 'v1.2.3', 'files' => [$recipe => $template]], 'api_key' => $leaked];
        file_put_contents($clean . '/kariricode.lock', json_encode($lock, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $lockRun = $scan($clean, ['--only=gitleaks'], $configuration([], ['gitleaks']), 'medium');
        unlink($clean . '/kariricode.lock');
        $lines = $located($lockRun['reports']['gitleaks']['findings'])['kariricode.lock'] ?? [];
        $check(1 === $lockRun['exit'] && ['generic-api-key'] === ($lines[5] ?? []) && ['generic-api-key'] === ($lines[8] ?? [])
            && 2 === count($lockRun['reasons']), 'both the recipe digest and the credential in kariricode.lock are reported and block');
        $check(! str_contains($lockRun['evidence'] . $lockRun['sarif'] . $lockRun['stdout'], $leaked), 'the planted credential stays private');

        // ── Operational failures are never a pass. ──
        $wrongPin = $scan($clean, ['--only=gitleaks'], $configuration(['gitleaks' => str_repeat('0', 64)], ['gitleaks']));
        $check(2 === $wrongPin['exit'] && ['incomplete:gitleaks:unavailable'] === $wrongPin['reasons'] && str_contains($wrongPin['stdout'], 'the executable was not admitted'), 'executable with another digest is unavailable');

        file_put_contents($clean . '/.gitleaksignore', "src/Settings.php:aws-access-token:3\n");
        $ignored = $scan($clean, ['--only=gitleaks'], $configuration([], ['gitleaks']));
        unlink($clean . '/.gitleaksignore');
        $check(2 === $ignored['exit'] && ['incomplete:gitleaks:error'] === $ignored['reasons'] && str_contains($ignored['stdout'], 'The project has a .gitleaksignore'), 'project with a .gitleaksignore is refused by the secret scan');

        mkdir($clean . '/src/locked', 0o000);
        $unreadable = $scan($clean, ['--only=gitleaks'], $configuration([], ['gitleaks']));
        chmod($clean . '/src/locked', 0o700);
        rmdir($clean . '/src/locked');
        $check(0 === posix_getuid() || (2 === $unreadable['exit'] && ['incomplete:gitleaks:error'] === $unreadable['reasons']), 'directory the secret scan cannot read is incomplete, not clean');

        file_put_contents($clean . '/src/Broken.php', "<?php\n\nfunction broken( {\n");
        $source = $configuration([], ['psalm-taint', 'semgrep']);
        $broken = $scan($clean, ['--only=psalm-taint,semgrep'], $source);
        unlink($clean . '/src/Broken.php');
        $check(2 === $broken['exit'] && ['incomplete:psalm-taint:error', 'incomplete:semgrep:error'] === $broken['reasons'] && str_contains($broken['stdout'], 'has a syntax error'), 'file with a syntax error makes both source scans incomplete');

        file_put_contents($clean . '/src/Suppressed.php', "<?php\n\n/** @psalm-suppress TaintedHtml */\nfunction suppressed(): void\n{\n    echo \$_GET['q'];\n}\n");
        $suppressed = $scan($clean, ['--only=psalm-taint'], $configuration([], ['psalm-taint']));
        unlink($clean . '/src/Suppressed.php');
        $check(2 === $suppressed['exit'] && str_contains($suppressed['stdout'], 'suppresses Psalm taint issues'), 'source that suppresses taint issues is refused');

        // Semgrep honours ignore files inside a Git repository and skips directories such as tests/ by default.
        mkdir($clean . '/src/tests');
        file_put_contents($clean . '/src/tests/Annotated.php', "<?php\n\nfunction annotated(string \$code): mixed\n{\n    return eval(\$code); // nosemgrep\n}\n");
        file_put_contents($clean . '/.semgrepignore', "src/\n");
        file_put_contents($clean . '/.gitignore', "src/\n");
        exec('git init --quiet ' . escapeshellarg($clean) . ' 2>&1', $ignoredOutput, $git);
        $hidden = $scan($clean, ['--only=semgrep'], $configuration([], ['semgrep']));
        exec('rm -rf ' . escapeshellarg($clean . '/.git') . ' ' . escapeshellarg($clean . '/src/tests'));
        unlink($clean . '/.semgrepignore');
        unlink($clean . '/.gitignore');
        $check(0 === $git && 1 === $hidden['exit'] && ['src/tests/Annotated.php'] === array_column($hidden['reports']['semgrep']['findings'], 'subject')
            && ['kcode.php.eval-of-dynamic-code'] === array_column($hidden['reports']['semgrep']['findings'], 'rule'), 'no ignore file, default ignore pattern or nosemgrep comment hides a finding from Semgrep');

        rename($clean . '/vendor', $clean . '/vendor.off');
        $noAutoloader = $scan($clean, ['--only=psalm-taint'], $configuration([], ['psalm-taint']));
        rename($clean . '/vendor.off', $clean . '/vendor');
        $check(2 === $noAutoloader['exit'] && str_contains($noAutoloader['stdout'], 'vendor/autoload.php is missing'), 'project without installed dependencies is refused by the taint analysis');

        rename($clean . '/.kcode/composer.lock', $clean . '/.kcode/composer.lock.off');
        $noToolchain = $scan($clean, ['--only=composer-audit-toolchain'], $configuration([], ['composer-audit-toolchain']));
        rename($clean . '/.kcode/composer.lock.off', $clean . '/.kcode/composer.lock');
        $check(2 === $noToolchain['exit'] && ['incomplete:composer-audit-toolchain:error'] === $noToolchain['reasons'] && str_contains($noToolchain['stdout'], 'The toolchain lock is missing'), 'missing toolchain lock is incomplete, not clean');

        $absent = $configuration([], ['composer-audit']);
        $entries = json_decode((string) file_get_contents($absent[0]), true, 16, JSON_THROW_ON_ERROR);
        foreach ($entries['providers'] as $index => $entry) {
            if ('semgrep' === $entry['id']) {
                $entries['providers'][$index]['path'] = $sandbox . '/not-installed/semgrep';
            }
        }
        $bytes = json_encode($entries, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        file_put_contents($sandbox . '/configuration-optional.json', $bytes);
        $skipped = $scan($clean, [], [$sandbox . '/configuration-optional.json', hash('sha256', $bytes)]);
        $check(0 === $skipped['exit'] && ! isset($skipped['reports']['semgrep']) && 5 === count($skipped['reports']) && str_contains($skipped['stdout'], 'semgrep: optional provider not run'), 'optional provider that is not installed is left out visibly; installed optional providers still run');

        // ── Configuration scan: file names, malformed files and refusals. ──
        $configurationOnly = $configuration([], ['semgrep-config']);
        $configurationScan = static fn(): array => $scan($clean, ['--only=semgrep-config'], $configurationOnly);
        /** @param list<array<string, mixed>> $findings */
        $places = static fn(array $findings): array => array_map(static fn(array $finding): array => [$finding['subject'], $finding['line'], $finding['rule']], $findings);

        $names = ['tools/Containerfile.ci', 'tools/app.Dockerfile', 'tools/dockerfile'];
        mkdir($clean . '/tools');
        foreach ($names as $name) {
            file_put_contents($clean . '/' . $name, "FROM php\n");
        }
        $named = $configurationScan();
        exec('rm -rf ' . escapeshellarg($clean . '/tools'));
        $check(0 === $named['exit'] && array_map(static fn(string $name): array => [$name, 1, 'kcode.config.dockerfile.base-image-untagged-or-latest'], $names) === $places($named['reports']['semgrep-config']['findings']), 'a Dockerfile is read under each of its documented names; a medium finding is reported without blocking');

        $malformed = $archive($corpus . '/malformed/config.txtar');
        foreach (['.github/workflows/broken.yml', 'Dockerfile.broken'] as $file) {
            file_put_contents($clean . '/' . $file, implode("\n", $malformed[$file]) . "\n");
            $unparsed = $configurationScan();
            unlink($clean . '/' . $file);
            $check(2 === $unparsed['exit'] && ['incomplete:semgrep-config:error'] === $unparsed['reasons'] && [] === $unparsed['reports']['semgrep-config']['findings'], 'malformed ' . $file . ' makes the configuration scan incomplete, not clean');
        }
        file_put_contents($clean . '/docker/php/garbled.ini', implode("\n", $malformed['docker/php/garbled.ini']) . "\n");
        $garbled = $configurationScan();
        unlink($clean . '/docker/php/garbled.ini');
        $check(1 === $garbled['exit'] && [['docker/php/garbled.ini', 2, 'kcode.config.php-ini.allow-url-include-enabled']] === $places($garbled['reports']['semgrep-config']['findings']), 'an ini file with unreadable lines is still checked line by line');

        $manifest = (string) file_get_contents($clean . '/composer.json');
        file_put_contents($clean . '/composer.json', implode("\n", $malformed['composer.json']) . "\n");
        $noManifest = $configurationScan();
        file_put_contents($clean . '/composer.json', json_encode(['name' => 'corpus/transport', 'config' => ['disable-tls' => true]], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        $transport = $configurationScan();
        file_put_contents($clean . '/composer.json', $manifest);
        $check(2 === $noManifest['exit'] && '' === $noManifest['stdout'] && '' === $noManifest['evidence'] && ! str_contains($noManifest['stderr'], 'Exception')
            && str_contains($noManifest['stderr'], 'No Composer project found: run inside a directory tree that has a valid composer.json.'), 'malformed composer.json is refused before any provider runs');
        $check(1 === $transport['exit'] && [['composer.json', 4, 'kcode.config.composer.insecure-transport']] === $places($transport['reports']['semgrep-config']['findings']), 'a manifest that disables TLS is reported and blocks');

        mkdir($clean . '/docker files');
        file_put_contents($clean . '/docker files/Dockerfile', "FROM php\n");
        $unnamed = $configurationScan();
        exec('rm -rf ' . escapeshellarg($clean . '/docker files'));
        $check(2 === $unnamed['exit'] && ['incomplete:semgrep-config:error'] === $unnamed['reasons'] && str_contains($unnamed['stdout'], 'semgrep-config: A configuration file has a name outside the characters'), 'configuration file with an unsupported name is refused, not left out');
    } finally {
        exec('chmod -R u+rwx ' . escapeshellarg($sandbox) . ' 2>/dev/null; rm -rf ' . escapeshellarg($sandbox));
    }

    fwrite(STDOUT, PHP_EOL . sprintf("%-26s %4s %4s %4s %4s  %9s  %6s\n", 'DETECTOR', 'TP', 'FP', 'FN', 'TN', 'PRECISION', 'RECALL'));
    ksort($matrix);
    foreach ($matrix as $detector => $cells) {
        fwrite(STDOUT, sprintf(
            "%-26s %4d %4d %4d %4d  %9s  %6s\n",
            $detector,
            $cells['TP'],
            $cells['FP'],
            $cells['FN'],
            $cells['TN'],
            0 === $cells['TP'] + $cells['FP'] ? 'n/a' : sprintf('%.2f', $cells['TP'] / ($cells['TP'] + $cells['FP'])),
            0 === $cells['TP'] + $cells['FN'] ? 'n/a' : sprintf('%.2f', $cells['TP'] / ($cells['TP'] + $cells['FN'])),
        ));
    }
    fwrite(STDOUT, PHP_EOL);
    foreach ($timings as $label => $seconds) {
        fwrite(STDOUT, sprintf("%-40s %5.1fs\n", $label, $seconds));
    }
    fwrite(STDOUT, sprintf(
        "\nSecurity scan real-tool regression: %d checks passed (%s, Composer %s, Psalm %s, Gitleaks %s, Semgrep %s, PHP %s, %.1fs).\n",
        $checks,
        basename($launcher),
        $versions['composer'],
        $versions['psalm'],
        $versions['gitleaks'],
        $versions['semgrep'],
        PHP_VERSION,
        (hrtime(true) - $started) / 1e9,
    ));
})($argv);
