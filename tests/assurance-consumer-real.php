<?php

declare(strict_types=1);

/**
 * Consumer acceptance of `kcode assure`: installs the two reference projects of tests/Fixtures/consumers,
 * a standalone library and a Symfony application, in a temporary directory and takes each one through
 * DevKit as its owner would: Composer install, `kcode init`, the earlier commands, both profiles, the
 * evidence export with a security scan, its verification by a consumer, real findings and a project
 * policy. It times the unified run, with and without its summary, against the same commands run one by one.
 *
 * Needs Linux, Git, a `composer` on the PATH and network access to packagist.org, for packages and
 * advisories. The Composer pin of the security scan is computed from that executable, for this test only.
 *
 * Usage: php tests/assurance-consumer-real.php [--kcode=<launcher>] [--project=<library|symfony-app>]
 *            [--runs=<1-20>] [--docker] [--report=<directory>]
 * The launcher defaults to bin/kcode; pass build/kcode.phar to test the PHAR. --runs sets how often each
 * timed command is repeated (default 3). --docker also runs each project through the container runtime:
 * it needs Docker with Compose v2 and builds the DevKit image when it is missing, which takes minutes;
 * the containers are removed afterwards, and so is an image this test built. --report keeps the
 * summaries and the measurements in an existing directory.
 */

(static function (array $argv): void {
    $options = ['kcode' => dirname(__DIR__) . '/bin/kcode', 'project' => null, 'runs' => '3', 'report' => null];
    $docker = false;
    $usage = false;
    foreach (array_slice($argv, 1) as $argument) {
        if ('--docker' === $argument) {
            $docker = true;
        } elseif (1 === preg_match('/\A--(kcode|project|runs|report)=(.+)\z/s', $argument, $match)) {
            $options[$match[1]] = $match[2];
        } else {
            $usage = true;
        }
    }
    $launcher = realpath((string) $options['kcode']);
    $composer = realpath(trim((string) shell_exec('command -v composer 2>/dev/null')));
    $report = null === $options['report'] ? null : realpath($options['report']);
    $projects = null === $options['project'] ? ['library', 'symfony-app'] : [$options['project']];
    if ($usage || 'Linux' !== PHP_OS_FAMILY || false === $launcher || false === $composer || false === $report || (null !== $report && ! is_dir($report))
        || 1 !== preg_match('/\A(?:[1-9]|1[0-9]|20)\z/', (string) $options['runs']) || [] !== array_diff($projects, ['library', 'symfony-app'])) {
        fwrite(STDERR, "Usage: php tests/assurance-consumer-real.php [--kcode=<launcher>] [--project=<library|symfony-app>] [--runs=<1-20>] [--docker] [--report=<directory>] (Linux, Git, Composer on the PATH)\n");
        exit(2);
    }
    $runs = (int) $options['runs'];
    $started = hrtime(true);
    $sandbox = sys_get_temp_dir() . '/kcode-consumer-real-' . bin2hex(random_bytes(8));
    if (! mkdir($sandbox, 0o700)) {
        throw new RuntimeException('Cannot create the sandbox.');
    }
    $sandbox = (string) realpath($sandbox);

    $checks = 0;
    $check = static function (bool $condition, string $label, string $detail = '') use (&$checks): void {
        if (! $condition) {
            throw new RuntimeException('Consumer acceptance failed: ' . $label . ('' === $detail ? '' : "\n" . $detail));
        }
        ++$checks;
        fwrite(STDOUT, 'PASS ' . $label . PHP_EOL);
    };

    /**
     * @param list<string> $command
     * @param array<string, string> $environment Variables added to the ones of this process
     * @return array{exit: int, stdout: string, stderr: string, seconds: float}
     */
    $run = static function (array $command, string $directory, array $environment = []) use ($sandbox): array {
        $start = hrtime(true);
        $process = proc_open(
            $command,
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $sandbox . '/stdout', 'w'], 2 => ['file', $sandbox . '/stderr', 'w']],
            $pipes,
            $directory,
            $environment + ['NO_COLOR' => '1'] + getenv(),
        );
        if (! is_resource($process)) {
            throw new RuntimeException('Cannot start ' . $command[0]);
        }
        $exit = proc_close($process);

        return ['exit' => $exit, 'stdout' => (string) file_get_contents($sandbox . '/stdout'), 'stderr' => (string) file_get_contents($sandbox . '/stderr'), 'seconds' => (hrtime(true) - $start) / 1e9];
    };
    /** @param list<string> $arguments */
    $kcode = static fn (array $arguments, string $directory, bool $container = false): array => $run([PHP_BINARY, $launcher, $container ? '--docker' : '--no-docker', ...$arguments], $directory);
    /** @param list<string> $arguments */
    $git = static function (array $arguments, string $directory) use ($run): string {
        $result = $run(['git', '-c', 'user.name=Consumer', '-c', 'user.email=consumer@example.invalid', '-c', 'commit.gpgsign=false', ...$arguments], $directory);
        if (0 !== $result['exit']) {
            throw new RuntimeException('git ' . $arguments[0] . ' failed: ' . $result['stderr']);
        }

        return $result['stdout'];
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

    /** @param array<string, mixed> $assurance The `assurance` entry of the project's devkit.php */
    $policy = static function (string $project, array $assurance): void {
        file_put_contents($project . '/devkit.php', "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export(['assurance' => $assurance], true) . ";\n");
    };

    /** @return array{string, string} The status and the note of a control in the output of a run */
    $line = static function (string $output, string $control): array {
        return 1 === preg_match(sprintf('/^  %s +([a-z]+) +[0-9.]+s(?:  (.+))?$/m', preg_quote($control, '/')), $output, $match) ? [$match[1], $match[2] ?? ''] : ['', ''];
    };

    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($composer) . ' --version --no-ansi 2>/dev/null', $lines);
    if (1 !== preg_match('/^Composer version (\d+\.\d+\.\d+)\b/m', implode("\n", $lines), $match)) {
        throw new RuntimeException('Cannot read the Composer version.');
    }
    $composerVersion = $match[1];

    /**
     * The owner documents of a security scan that runs the given dependency audits with the Composer of this machine.
     * @param list<string> $providers
     * @return list<string> The four options that name them
     */
    $documents = static function (array $providers, string $threshold) use ($sandbox, $composer, $composerVersion): array {
        $entry = ['version' => $composerVersion, 'path' => $composer, 'sha256' => (string) hash_file('sha256', $composer), 'timeout_ms' => 240_000, 'output_bytes' => 8_388_608];
        $files = [
            'config' => json_encode(['schema_version' => '1.0', 'required' => $providers, 'providers' => array_map(static fn (string $id): array => ['id' => $id] + $entry, $providers)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            'policy' => json_encode(['minimum_blocking_severity' => $threshold, 'schema_version' => '1.0'], JSON_THROW_ON_ERROR),
        ];
        $arguments = [];
        foreach ($files as $name => $bytes) {
            $path = sprintf('%s/security-%s-%s.json', $sandbox, $name, substr(hash('sha256', $bytes), 0, 12));
            file_put_contents($path, $bytes);
            $arguments[] = sprintf('--security-%s=%s', $name, $path);
            $arguments[] = sprintf('--security-%s-sha256=%s', $name, hash('sha256', $bytes));
        }

        return $arguments;
    };

    /** @return array<string, mixed> */
    $summary = static fn (string $directory): array => (array) json_decode((string) file_get_contents($directory . '/assurance.json'), true, 32, JSON_THROW_ON_ERROR);
    $digest = static fn (string $output): string => 1 === preg_match('/^Summary SHA-256: ([0-9a-f]{64})$/m', $output, $match) ? $match[1] : '';

    /**
     * Medians of three ways to run the same controls: the commands one by one, one unified run, and one unified
     * run that also writes its summary. The order alternates between repetitions, so no way always runs first.
     * The fourth median is the launcher process alone: the unified run starts one more of them than the commands.
     * @param array<string, list<string>> $commands The command of each control
     * @param list<string> $declared The source the summary is declared for
     * @return array{runs: int, direct_seconds: float, unified_seconds: float, evidence_seconds: float, plan_seconds: float}
     */
    $time = static function (string $project, array $commands, string $profile, bool $container, array $declared) use ($sandbox, $runs, $kcode): array {
        $directory = $sandbox . '/timing-evidence';
        if (! is_dir($directory)) {
            mkdir($directory, 0o700);
        }
        /** @param list<string> $arguments */
        $timed = static function (array $arguments) use ($kcode, $project, $container): float {
            $result = $kcode($arguments, $project, $container);
            if (0 !== $result['exit']) {
                throw new RuntimeException('A timed run did not pass: kcode ' . implode(' ', $arguments) . "\n" . $result['stdout'] . $result['stderr']);
            }

            return $result['seconds'];
        };
        $measure = [
            'direct' => static fn (): float => array_sum(array_map($timed, array_values($commands))),
            'unified' => static fn (): float => $timed(['assure', '--profile=' . $profile]),
            'evidence' => static fn (): float => $timed(['assure', '--profile=' . $profile, '--evidence=' . $directory, ...$declared]),
            'plan' => static fn (): float => $timed(['assure', '--profile=' . $profile, '--plan']),
        ];
        $seconds = ['direct' => [], 'unified' => [], 'evidence' => [], 'plan' => []];
        for ($iteration = 0; $iteration < $runs; ++$iteration) {
            foreach (0 === $iteration % 2 ? ['direct', 'unified', 'evidence', 'plan'] : ['plan', 'evidence', 'unified', 'direct'] as $way) {
                $seconds[$way][] = $measure[$way]();
            }
        }
        $median = static function (array $values) use ($runs): float {
            sort($values);

            return round($values[intdiv($runs, 2)], 3);
        };

        return ['runs' => $runs] + array_combine(['direct_seconds', 'unified_seconds', 'evidence_seconds', 'plan_seconds'], array_map($median, array_values($seconds)));
    };

    $commands = ['style' => ['cs:fix', '--check'], 'static-analysis' => ['analyse'], 'tests' => ['test'], 'dependencies' => ['security']];
    $measurements = [];
    $versions = [];

    /**
     * @param list<string> $controls The controls of the standard profile for this project, in the order of a run
     * @param list<string> $audits The dependency audits of its security scan
     * @param array{string, string, string} $style A source file, a statement of it and the same statement with a style violation
     */
    $accept = static function (string $name, array $controls, array $audits, array $style, string $namespace) use (
        $sandbox,
        $composer,
        $report,
        $commands,
        $check,
        $run,
        $kcode,
        $git,
        $archive,
        $policy,
        $line,
        $documents,
        $summary,
        $digest,
        $time,
        &$measurements,
        &$versions,
    ): string {
        $project = $sandbox . '/' . $name;
        foreach ($archive(__DIR__ . '/Fixtures/consumers/' . $name . '.txtar') as $file => $content) {
            if (! is_dir(dirname($project . '/' . $file))) {
                mkdir(dirname($project . '/' . $file), 0o700, true);
            }
            file_put_contents($project . '/' . $file, $content);
        }

        // Installation, as the owner of the project does it.
        $install = $run([$composer, 'install', '--no-interaction', '--no-progress', '--no-plugins', '--no-scripts'], $project);
        $check(0 === $install['exit'] && is_file($project . '/vendor/autoload.php'), $name . ': Composer installs the project', $install['stderr']);
        $git(['init', '--quiet'], $project);
        $git(['add', '--all'], $project);
        $git(['commit', '--quiet', '--message=Reference project'], $project);
        $revision = trim($git(['rev-parse', 'HEAD'], $project));
        $source = hash('sha256', $git(['archive', '--format=tar', 'HEAD'], $project));
        $init = $kcode(['init'], $project);
        $check(0 === $init['exit'] && is_file($project . '/.kcode/vendor/bin/phpunit'), $name . ': kcode init installs the toolchain', $init['stdout'] . $init['stderr']);
        $check('' === trim($git(['status', '--porcelain'], $project)), $name . ': the installed project is still a clean checkout');
        $declared = ['--revision=' . $revision, '--source-sha256=' . $source, '--state=clean'];
        $changed = ['--revision=' . $revision, '--source-sha256=' . $source, '--state=dirty'];
        // The versions under test: the tools of the toolchain and the packages the project itself requires.
        $required = array_keys((array) (((array) json_decode((string) file_get_contents($project . '/composer.json'), true, 16, JSON_THROW_ON_ERROR))['require'] ?? []));
        foreach (['/.kcode/composer.lock' => ['friendsofphp/php-cs-fixer', 'phpstan/phpstan', 'phpunit/phpunit', 'vimeo/psalm'], '/composer.lock' => $required] as $lock => $names) {
            $resolved = (array) json_decode((string) file_get_contents($project . $lock), true, 64, JSON_THROW_ON_ERROR);
            foreach ((array) ($resolved['packages'] ?? []) as $package) {
                if (is_array($package) && in_array($package['name'] ?? null, $names, true)) {
                    $versions[$name][(string) $package['name']] = (string) $package['version'];
                }
            }
        }

        // The earlier commands, one by one, then the same controls as one run.
        foreach (array_intersect_key($commands, array_flip($controls)) as $control => $command) {
            $direct = $kcode($command, $project);
            $check(0 === $direct['exit'], sprintf('%s: kcode %s passes on its own', $name, implode(' ', $command)), $direct['stdout'] . $direct['stderr']);
        }
        $plan = $kcode(['assure', '--plan'], $project);
        preg_match_all('/^  ([a-z-]+) +[a-z]+ +(?:yes|no) +(?:profile|project) +kcode /m', $plan['stdout'], $rows);
        $check(0 === $plan['exit'] && $controls === $rows[1], $name . ': the plan of the standard profile lists the controls of this project', $plan['stdout']);
        $fast = $kcode(['assure', '--profile=fast'], $project);
        $check(0 === $fast['exit'] && ['passed', ''] === $line($fast['stdout'], 'style') && ['passed', ''] === $line($fast['stdout'], 'static-analysis'), $name . ': the fast profile passes', $fast['stdout'] . $fast['stderr']);
        $standard = $kcode(['assure'], $project);
        $statuses = array_map(static fn (string $control): string => $line($standard['stdout'], $control)[0], $controls);
        $check(0 === $standard['exit'] && [...array_fill(0, count($controls) - 1, 'passed'), 'unavailable'] === $statuses, $name . ': the standard profile passes and shows the optional scan it could not run', $standard['stdout'] . $standard['stderr']);

        // What the unified run adds to the time of the same commands, and what its summary adds to that.
        foreach (['fast' => ['style', 'static-analysis'], 'standard' => array_slice($controls, 0, -1)] as $profile => $selected) {
            $measurements[] = ['project' => $name, 'profile' => $profile, 'execution' => 'host'] + $time($project, array_intersect_key($commands, array_flip($selected)), $profile, false, $declared);
        }

        // Evidence export with the security scan, and its verification outside the project.
        $evidence = $sandbox . '/' . $name . '-evidence';
        mkdir($evidence, 0o700);
        $owner = $documents($audits, 'high');
        $export = $kcode(['assure', '--evidence=' . $evidence, ...$declared, ...$owner], $project);
        $record = 0 === $export['exit'] ? $summary($evidence) : [];
        $check(0 === $export['exit'] && ['passed', ''] === $line($export['stdout'], 'security-scan'), $name . ': the run with the owner documents passes, the security scan included', $export['stdout'] . $export['stderr']);
        $check(
            ['outcome' => 'passed', 'reasons' => []] === $record['decision'] && ['revision' => $revision, 'source_sha256' => $source, 'dirty' => false] === $record['context']
            && $controls === array_column($record['results'], 'id') && ['security-evidence.json', 'security.sarif'] === array_column(end($record['results'])['evidence'], 'file')
            && 'host' === $record['tools']['execution'] && [] !== $record['tools']['packages'] && hash_file('sha256', $evidence . '/assurance.json') === $digest($export['stdout']),
            $name . ': the summary records the declared source, every result, the reports of the scan and the tools',
        );
        $verify = static fn (array $source, array $owner, string $sha256): array => $kcode(['assure', '--verify=' . $evidence, '--sha256=' . $sha256, ...$source, ...$owner], $sandbox);
        $verified = $verify($declared, $owner, $digest($export['stdout']));
        $check(0 === $verified['exit'] && str_contains($verified['stdout'], 'Verification: verified.'), $name . ': a consumer verifies the summary and its reports outside the project', $verified['stdout'] . $verified['stderr']);
        $check(2 === $verify($changed, $owner, $digest($export['stdout']))['exit'], $name . ': the summary does not verify for another state of the source');
        $check(2 === $verify($declared, [], $digest($export['stdout']))['exit'], $name . ': the scan evidence does not verify without the owner documents');
        $sarif = (string) file_get_contents($evidence . '/security.sarif');
        file_put_contents($evidence . '/security.sarif', $sarif . "\n");
        $tampered = $verify($declared, $owner, $digest($export['stdout']));
        $check(2 === $tampered['exit'] && str_contains($tampered['stdout'], 'evidence-digest-mismatch'), $name . ': a changed report is refused');
        file_put_contents($evidence . '/security.sarif', $sarif);
        if (null !== $report) {
            copy($evidence . '/assurance.json', sprintf('%s/%s-assurance.json', $report, $name));
        }

        // Real findings: a style violation, then a failing test.
        [$file, $clean, $violation] = $style;
        $original = (string) file_get_contents($project . '/' . $file);
        file_put_contents($project . '/' . $file, str_replace($clean, $violation, $original));
        $direct = $kcode($commands['style'], $project);
        $unified = $kcode(['assure', '--profile=fast'], $project);
        $check(8 === $direct['exit'] && 1 === $unified['exit'] && ['failed', 'the command reported findings (exit status 8)'] === $line($unified['stdout'], 'style') && 'passed' === $line($unified['stdout'], 'static-analysis')[0], $name . ': a style violation fails the run, as it fails the style check', $unified['stdout']);
        file_put_contents($project . '/' . $file, $original);
        file_put_contents($project . '/tests/Unit/BrokenTest.php', sprintf("<?php\n\ndeclare(strict_types=1);\n\nnamespace %s;\n\nuse PHPUnit\\Framework\\TestCase;\n\nfinal class BrokenTest extends TestCase\n{\n    public function testFails(): void\n    {\n        self::assertSame(1, 2);\n    }\n}\n", $namespace));
        $direct = $kcode($commands['tests'], $project);
        $unified = $kcode(['assure'], $project);
        $check(1 === $direct['exit'] && 1 === $unified['exit'] && ['failed', 'the command reported findings (exit status 1)'] === $line($unified['stdout'], 'tests') && 'passed' === $line($unified['stdout'], 'style')[0], $name . ': a failing test fails the run, as it fails the test command', $unified['stdout']);
        unlink($project . '/tests/Unit/BrokenTest.php');

        // A policy of the project: a control it requires and cannot run, the same control as optional, then more controls.
        $shipped = is_file($project . '/devkit.php') ? (string) file_get_contents($project . '/devkit.php') : null;
        $policy($project, ['profiles' => ['fast' => ['mutation' => true]]]);
        $required = $kcode(['assure', '--profile=fast'], $project);
        $check(2 === $required['exit'] && ['unavailable', 'a tool of this control is not installed (exit status 127); the control is required'] === $line($required['stdout'], 'mutation'), $name . ': a required control whose tool is not installed makes the run incomplete', $required['stdout']);
        $policy($project, ['profiles' => ['fast' => ['mutation' => ['required' => false]]]]);
        $optional = $kcode(['assure', '--profile=fast'], $project);
        $check(0 === $optional['exit'] && ['unavailable', 'a tool of this control is not installed (exit status 127); the control is optional'] === $line($optional['stdout'], 'mutation'), $name . ': the same control as an optional one is shown and does not block', $optional['stdout']);
        $policy($project, ['profile' => 'fast', 'profiles' => ['fast' => ['tests' => ['arguments' => ['--suite=Unit']], 'complexity' => true, 'architecture' => true, 'documentation' => true, 'secrets' => true]]]);
        $plan = $kcode(['assure', '--plan'], $project);
        preg_match_all('/^  ([a-z-]+) +[a-z]+ +yes +(profile|project) +kcode (.+)$/m', $plan['stdout'], $rows);
        $check(
            ['style', 'static-analysis', 'tests', 'complexity', 'architecture', 'documentation', 'secrets'] === $rows[1] && ['profile', 'profile', 'project', 'project', 'project', 'project', 'project'] === $rows[2] && 'test --suite=Unit' === $rows[3][2],
            $name . ': the plan shows the controls and the arguments the project adds',
            $plan['stdout'],
        );
        $owned = $sandbox . '/' . $name . '-policy-evidence';
        mkdir($owned, 0o700);
        $extended = $kcode(['assure', '--evidence=' . $owned, ...$changed], $project);
        $record = 0 === $extended['exit'] ? $summary($owned) : [];
        $check(
            0 === $extended['exit'] && 'fast' === $record['profile'] && ['passed'] === array_values(array_unique(array_column($record['results'], 'status')))
            && is_file($owned . '/architecture.json') && is_file($owned . '/knowledge.json') && true === $record['context']['dirty'],
            $name . ': the policy of the project runs seven controls and exports the architecture and knowledge reports',
            $extended['stdout'] . $extended['stderr'],
        );
        $verified = $kcode(['assure', '--verify=' . $owned, '--sha256=' . $digest($extended['stdout']), ...$changed], $sandbox);
        $check(0 === $verified['exit'], $name . ': that summary verifies with its reports', $verified['stdout'] . $verified['stderr']);
        if (null !== $report) {
            copy($owned . '/assurance.json', sprintf('%s/%s-policy-assurance.json', $report, $name));
        }
        null === $shipped ? unlink($project . '/devkit.php') : file_put_contents($project . '/devkit.php', $shipped);

        return $project;
    };

    $images = [];
    $containers = [];

    /**
     * The standard profile of an installed project through the container runtime. The container runs the
     * toolchain the host installed: the project is mounted at the same path.
     * @param list<string> $controls The controls of the standard profile for this project, in the order of a run
     */
    $contain = static function (string $name, string $project, array $controls) use ($sandbox, $report, $commands, $check, $kcode, $git, $summary, $time, &$measurements, &$images, &$containers): void {
        $before = explode("\n", (string) shell_exec('docker image ls --format "{{.Repository}}:{{.Tag}}" 2>/dev/null'));
        $containers[] = $project;
        $up = $kcode(['up'], $project, true);
        $check(0 === $up['exit'], $name . ': the container of the project starts', $up['stdout'] . $up['stderr']);
        $tag = 1 === preg_match('/^\s+image: "([^"]+)"$/m', (string) file_get_contents($project . '/.kcode/docker/compose.yaml'), $match) ? $match[1] : '';
        if ('' !== $tag && ! in_array($tag, $before, true)) {
            $images[$tag] = true;
        }
        $evidence = $sandbox . '/' . $name . '-docker-evidence';
        mkdir($evidence, 0o700);
        $source = ['--revision=' . trim($git(['rev-parse', 'HEAD'], $project)), '--source-sha256=' . hash('sha256', $git(['archive', '--format=tar', 'HEAD'], $project)), '--state=clean'];
        $contained = $kcode(['assure', '--evidence=' . $evidence, ...$source], $project, true);
        $record = 0 === $contained['exit'] ? $summary($evidence) : [];
        $check(
            0 === $contained['exit'] && 'docker' === $record['tools']['execution'] && [...array_fill(0, count($controls) - 1, 'passed'), 'unavailable'] === array_column($record['results'], 'status'),
            $name . ': the standard profile passes through the container, and the scan of the host stays unavailable without its inputs',
            $contained['stdout'] . $contained['stderr'],
        );
        $verified = $kcode(['assure', '--verify=' . $evidence, '--sha256=' . hash_file('sha256', $evidence . '/assurance.json'), ...$source], $sandbox);
        $check(0 === $verified['exit'], $name . ': the summary of the container run verifies on the host', $verified['stdout'] . $verified['stderr']);
        if (null !== $report) {
            copy($evidence . '/assurance.json', sprintf('%s/%s-docker-assurance.json', $report, $name));
        }
        $measurements[] = ['project' => $name, 'profile' => 'standard', 'execution' => 'docker']
            + $time($project, array_intersect_key($commands, array_flip(array_slice($controls, 0, -1))), 'standard', true, $source);
    };

    try {
        if (in_array('library', $projects, true)) {
            $project = $accept(
                'library',
                ['style', 'static-analysis', 'tests', 'security-scan'],
                ['composer-audit-toolchain'],
                ['src/Temperature.php', 'return $this->celsius;', 'RETURN $this->celsius;'],
                'Fixture\\Temperature\\Tests\\Unit',
            );

            // A dependency with known advisories: the audit of the project and the scan of its lock both report it.
            $policy($project, []);
            $require = $run([$composer, 'require', 'erusev/parsedown:1.6.4', '--no-interaction', '--no-progress', '--no-plugins', '--no-scripts', '--no-audit'], $project, ['COMPOSER_NO_SECURITY_BLOCKING' => '1']);
            $check(0 === $require['exit'], 'library: a dependency with known advisories is installed', $require['stderr']);
            $audit = $kcode(['security'], $project);
            $evidence = $sandbox . '/library-finding-evidence';
            mkdir($evidence, 0o700);
            $source = ['--revision=' . trim($git(['rev-parse', 'HEAD'], $project)), '--source-sha256=' . hash('sha256', $git(['archive', '--format=tar', 'HEAD'], $project)), '--state=dirty'];
            $owner = $documents(['composer-audit'], 'low');
            $unified = $kcode(['assure', '--evidence=' . $evidence, ...$source, ...$owner], $project);
            $record = 1 === $unified['exit'] ? $summary($evidence) : [];
            $check(
                0 !== $audit['exit'] && 1 === $unified['exit'] && 'failed' === $line($unified['stdout'], 'dependencies')[0] && 'failed' === $line($unified['stdout'], 'security-scan')[0]
                && ['outcome' => 'failed', 'reasons' => ['control_failed:dependencies', 'control_failed:security-scan']] === $record['decision'],
                'library: the vulnerable dependency fails the dependency audit and the security scan of the run',
                $unified['stdout'] . $unified['stderr'],
            );
            $check(! str_contains((string) file_get_contents($evidence . '/assurance.json'), 'parsedown'), 'library: the summary names no package and repeats no advisory text');
            $verified = $kcode(['assure', '--verify=' . $evidence, '--sha256=' . $digest($unified['stdout']), ...$source, ...$owner], $sandbox);
            $check(1 === $verified['exit'] && str_contains($verified['stdout'], 'Result: failed, as the summary records it.'), 'library: the failed summary verifies and repeats its decision', $verified['stdout']);
            if (null !== $report) {
                copy($evidence . '/assurance.json', $report . '/library-finding-assurance.json');
            }
            // Back to the committed project; its lock is not committed, so Composer writes it again.
            $git(['checkout', '--quiet', '--', '.'], $project);
            unlink($project . '/composer.lock');
            $restore = $run([$composer, 'install', '--no-interaction', '--no-progress', '--no-plugins', '--no-scripts'], $project);
            $check(0 === $restore['exit'] && ! is_dir($project . '/vendor/erusev') && '' === trim($git(['status', '--porcelain'], $project)), 'library: the project is restored', $restore['stderr']);

            if ($docker) {
                $contain('library', $project, ['style', 'static-analysis', 'tests', 'security-scan']);
            }
        }
        if (in_array('symfony-app', $projects, true)) {
            $project = $accept(
                'symfony-app',
                ['style', 'static-analysis', 'tests', 'dependencies', 'security-scan'],
                ['composer-audit', 'composer-audit-toolchain'],
                ['src/Controller/StatusController.php', 'return new JsonResponse(', 'RETURN new JsonResponse('],
                'App\\Tests\\Unit',
            );
            if ($docker) {
                $contain('symfony-app', $project, ['style', 'static-analysis', 'tests', 'dependencies', 'security-scan']);
            }
        }
        if (null !== $report) {
            file_put_contents($report . '/measurements.json', json_encode(['php' => PHP_VERSION, 'composer' => $composerVersion, 'launcher' => basename($launcher), 'tools' => $versions, 'measurements' => $measurements], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
        }
    } finally {
        foreach ($containers as $running) {
            $kcode(['down'], $running, true);
        }
        foreach (array_keys($images) as $tag) {
            exec('docker image rm ' . escapeshellarg($tag) . ' >/dev/null 2>&1');
        }
        exec('rm -rf ' . escapeshellarg($sandbox));
    }

    foreach ($measurements as $measurement) {
        fwrite(STDOUT, sprintf(
            "TIME %s, %s profile, %s: commands one by one %.2fs, unified run %.2fs (%+.2fs), with its summary %.2fs (%+.2fs), launcher alone %.2fs; median of %d.\n",
            $measurement['project'],
            $measurement['profile'],
            $measurement['execution'],
            $measurement['direct_seconds'],
            $measurement['unified_seconds'],
            $measurement['unified_seconds'] - $measurement['direct_seconds'],
            $measurement['evidence_seconds'],
            $measurement['evidence_seconds'] - $measurement['direct_seconds'],
            $measurement['plan_seconds'],
            $measurement['runs'],
        ));
    }
    fwrite(STDOUT, sprintf(
        "Consumer acceptance: %d checks passed (%s, %s, Composer %s, PHP %s, %.1fs).\n",
        $checks,
        basename($launcher),
        implode(' and ', $projects) . ($docker ? ', with the container runtime' : ''),
        $composerVersion,
        PHP_VERSION,
        (hrtime(true) - $started) / 1e9,
    ));
})($argv);
