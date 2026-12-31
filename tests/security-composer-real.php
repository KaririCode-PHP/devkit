<?php

declare(strict_types=1);

/**
 * Real-tool test of `kcode security:sca`: runs an actual Composer executable against the reference
 * locks in tests/Fixtures/composer-audit, as the project lock and as the toolchain lock in `.kcode/`.
 * Needs network access to packagist.org and `composer install` in this repository. The pin is
 * computed from the given executable, for this test only.
 *
 * Usage: php tests/security-composer-real.php <composer-executable> [<kcode-launcher>]
 * The launcher defaults to bin/kcode; pass build/kcode.phar to test the PHAR.
 */

(static function (array $argv): void {
    $composer = realpath($argv[1] ?? '');
    $launcher = realpath($argv[2] ?? __DIR__ . '/../bin/kcode');
    if ('Linux' !== PHP_OS_FAMILY || false === $composer || ! is_file($composer) || false === $launcher) {
        fwrite(STDERR, "Usage: php tests/security-composer-real.php <composer-executable> [<kcode-launcher>] (Linux)\n");
        exit(2);
    }
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($composer) . ' --version --no-ansi 2>/dev/null', $lines);
    if (1 !== preg_match('/^Composer version (\d+\.\d+\.\d+)\b/m', implode("\n", $lines), $match)) {
        throw new RuntimeException('Cannot read the Composer version.');
    }
    $version = $match[1];
    $digest = (string) hash_file('sha256', $composer);
    $sandbox = sys_get_temp_dir() . '/kcode-composer-real-' . bin2hex(random_bytes(8));
    if (! mkdir($sandbox . '/home', 0o700, true)) {
        throw new RuntimeException('Cannot create the sandbox.');
    }
    $sandbox = (string) realpath($sandbox);

    $checks = 0;
    $check = static function (bool $condition, string $label) use (&$checks): void {
        if (! $condition) {
            throw new RuntimeException('Composer real-tool test failed: ' . $label);
        }
        ++$checks;
        fwrite(STDOUT, 'PASS ' . $label . PHP_EOL);
    };

    /**
     * @param array<string, mixed> $manifest Keys replaced in the fixture manifest
     * @param array{fixture: string, manifest?: array<string, mixed>}|null $toolchain Fixture written as the toolchain lock in `.kcode/`
     * @return array{exit: int, stderr: string, reasons: list<string>, provider: ?string, status: ?string, findings: list<array<string, mixed>>, evidence: string}
     */
    $audit = static function (string $fixture, array $manifest = [], ?string $lock = null, ?string $pin = null, ?array $toolchain = null, ?string $scope = null) use ($composer, $launcher, $version, $digest, $sandbox): array {
        $project = $sandbox . '/project-' . bin2hex(random_bytes(4));
        mkdir($project, 0o700);
        $write = static function (string $directory, string $fixture, array $manifest, ?string $lock): void {
            $source = __DIR__ . '/Fixtures/composer-audit/' . $fixture;
            // Decoded as objects so an empty "require" stays an object when written back.
            $data = json_decode((string) file_get_contents($source . '/manifest.json'), false, 16, JSON_THROW_ON_ERROR);
            foreach ($manifest as $key => $value) {
                $data->{$key} = $value;
            }
            file_put_contents($directory . '/composer.json', json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            file_put_contents($directory . '/composer.lock', $lock ?? (string) file_get_contents($source . '/lock.json'));
        };
        $write($project, $fixture, $manifest, $lock);
        if (null !== $toolchain) {
            mkdir($project . '/.kcode', 0o700);
            $write($project . '/.kcode', $toolchain['fixture'], $toolchain['manifest'] ?? [], null);
        }
        $command = [
            PHP_BINARY, $launcher, '--no-docker', 'security:sca', '--json',
            '--composer=' . $composer, '--composer-version=' . $version, '--composer-sha256=' . ($pin ?? $digest),
            '--composer-home=' . $sandbox . '/home', '--revision=' . str_repeat('a', 40),
            '--source-sha256=' . hash_file('sha256', $project . '/composer.lock'), '--state=dirty',
            ...(null === $scope ? [] : ['--scope=' . $scope]),
        ];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $project);
        if (! is_resource($process)) {
            throw new RuntimeException('Cannot start kcode.');
        }
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        $exit = proc_close($process);
        $evidence = '' === trim($stdout) ? [] : json_decode($stdout, true, 32, JSON_THROW_ON_ERROR);

        return [
            'exit' => $exit, 'stderr' => $stderr, 'evidence' => $stdout,
            'reasons' => $evidence['decision']['reasons'] ?? [],
            'provider' => $evidence['reports'][0]['provider'] ?? null,
            'status' => $evidence['reports'][0]['status'] ?? null,
            'findings' => $evidence['reports'][0]['findings'] ?? [],
        ];
    };
    /** @param list<array<string, mixed>> $findings */
    $has = (static fn(array $findings, string $package, string $rule, ?string $cve): bool => array_any($findings, fn($finding): bool => $package === $finding['subject'] && $rule === $finding['rule'] && $cve === $finding['cve']
        && 'sca' === $finding['category'] && 'package' === $finding['subject_kind']));

    $started = hrtime(true);

    try {
        $clean = $audit('clean');
        $check(0 === $clean['exit'] && 'complete' === $clean['status'] && [] === $clean['findings'] && '' === $clean['stderr'], 'clean lock passes');

        $vulnerable = $audit('vulnerable');
        $check(1 === $vulnerable['exit'] && 'complete' === $vulnerable['status'], 'vulnerable lock exits 1 with a complete report');
        $check($has($vulnerable['findings'], 'erusev/parsedown', 'PKSA-x5pn-v2gj-rt1g', 'CVE-2019-10905')
            && $has($vulnerable['findings'], 'erusev/parsedown', 'PKSA-m4n3-db3z-ggrg', 'CVE-2018-1000162'), 'advisory and CVE identifiers preserved');
        $check($has($vulnerable['findings'], 'paragonie/random_compat', 'PKSA-cncr-q695-v65g', null), 'advisory without CVE preserved');
        $check([] === array_diff(array_column($vulnerable['findings'], 'severity'), ['unknown', 'low', 'medium', 'high', 'critical']), 'severities are normalized values');
        $check(! str_contains($vulnerable['evidence'], 'Injection') && ! str_contains($vulnerable['evidence'], 'github.com') && ! str_contains($vulnerable['evidence'], 'affectedVersions'), 'titles, links and raw fields are not exported');

        $abandoned = $audit('abandoned');
        $check(1 === $abandoned['exit'] && 1 === count($abandoned['findings']) && $has($abandoned['findings'], 'fzaninotto/faker', 'composer-abandoned', null)
            && 'unknown' === $abandoned['findings'][0]['severity'], 'abandoned package is a blocking finding');

        $mixed = $audit('mixed');
        $check(1 === $mixed['exit'] && $has($mixed['findings'], 'fzaninotto/faker', 'composer-abandoned', null)
            && $has($mixed['findings'], 'erusev/parsedown', 'PKSA-x5pn-v2gj-rt1g', 'CVE-2019-10905'), 'advisories and abandoned packages reported together');

        $empty = $audit('empty');
        $check(0 === $empty['exit'] && 'complete' === $empty['status'] && [] === $empty['findings'], 'lock without packages passes');

        $library = $audit('clean', ['type' => 'library']);
        $check(0 === $library['exit'] && 'complete' === $library['status'], 'library without a version passes (no root-version warning)');

        $unreachable = $audit('vulnerable', ['repositories' => [['type' => 'composer', 'url' => 'https://127.0.0.1:9']]]);
        $check(2 === $unreachable['exit'] && ['incomplete:composer-audit:error'] === $unreachable['reasons'] && [] === $unreachable['findings'], 'unreachable advisory source is incomplete, not clean');

        $malformed = $audit('clean', [], '{"packages": [');
        $check(2 === $malformed['exit'] && ['incomplete:composer-audit:error'] === $malformed['reasons'], 'malformed lock is incomplete');

        $disabled = $audit('vulnerable', ['repositories' => [['packagist.org' => false]]]);
        $check(2 === $disabled['exit'] && 2 === (json_decode($disabled['evidence'], true, 32, JSON_THROW_ON_ERROR)['exit_code'] ?? null) && null === $disabled['provider'], 'project that disables packagist.org is refused');

        $wrongPin = $audit('clean', [], null, str_repeat('0', 64));
        $check(2 === $wrongPin['exit'] && ['incomplete:composer-audit:unavailable'] === $wrongPin['reasons'], 'wrong executable digest is unavailable');

        // The toolchain lock in .kcode/ is its own provider: neither lock answers for the other.
        $tools = $audit('clean', [], null, null, ['fixture' => 'vulnerable'], 'toolchain');
        $check(1 === $tools['exit'] && 'composer-audit-toolchain' === $tools['provider'] && 'complete' === $tools['status']
            && $has($tools['findings'], 'erusev/parsedown', 'PKSA-x5pn-v2gj-rt1g', 'CVE-2019-10905')
            && $has($tools['findings'], 'paragonie/random_compat', 'PKSA-cncr-q695-v65g', null), 'vulnerable toolchain lock is reported by the toolchain provider');
        $check(['composer-audit-toolchain'] === array_values(array_unique(array_column($tools['findings'], 'provider'))), 'toolchain findings carry the toolchain provider');

        $projectOnly = $audit('clean', [], null, null, ['fixture' => 'vulnerable'], 'project');
        $check(0 === $projectOnly['exit'] && 'composer-audit' === $projectOnly['provider'] && [] === $projectOnly['findings'], 'project audit does not report the toolchain lock');

        $toolsClean = $audit('vulnerable', [], null, null, ['fixture' => 'clean'], 'toolchain');
        $check(0 === $toolsClean['exit'] && 'composer-audit-toolchain' === $toolsClean['provider'] && [] === $toolsClean['findings'], 'toolchain audit does not report the project lock');

        $toolsEmpty = $audit('clean', [], null, null, ['fixture' => 'empty'], 'toolchain');
        $check(0 === $toolsEmpty['exit'] && 'complete' === $toolsEmpty['status'] && [] === $toolsEmpty['findings'], 'toolchain lock without packages passes');

        $noTools = $audit('clean', [], null, null, null, 'toolchain');
        $check(2 === $noTools['exit'] && 2 === (json_decode($noTools['evidence'], true, 32, JSON_THROW_ON_ERROR)['exit_code'] ?? null) && null === $noTools['provider'], 'missing toolchain lock is refused, not clean');

        $hidden = $audit('clean', [], null, null, ['fixture' => 'vulnerable', 'manifest' => ['config' => ['audit' => ['ignore' => ['PKSA-x5pn-v2gj-rt1g']]]]], 'toolchain');
        $check(2 === $hidden['exit'] && 2 === (json_decode($hidden['evidence'], true, 32, JSON_THROW_ON_ERROR)['exit_code'] ?? null) && null === $hidden['provider'], 'toolchain manifest with an audit policy is refused');

        $toolsUnreachable = $audit('clean', [], null, null, ['fixture' => 'vulnerable', 'manifest' => ['repositories' => [['type' => 'composer', 'url' => 'https://127.0.0.1:9']]]], 'toolchain');
        $check(2 === $toolsUnreachable['exit'] && ['incomplete:composer-audit-toolchain:error'] === $toolsUnreachable['reasons'] && [] === $toolsUnreachable['findings'], 'unreachable advisory source is incomplete for the toolchain too');
    } finally {
        exec('rm -rf ' . escapeshellarg($sandbox));
    }
    fwrite(STDOUT, sprintf(
        "Composer real-tool test: %d checks passed (%s, Composer %s, sha256 %s, PHP %s, %.1fs).\n",
        $checks,
        basename($launcher),
        $version,
        $digest,
        PHP_VERSION,
        (hrtime(true) - $started) / 1e9,
    ));
})($argv);
