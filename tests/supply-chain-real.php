<?php

declare(strict_types=1);

/**
 * Real-tool regression of the dependency inventory and review (`kcode sbom`, `kcode security:dependencies`).
 * It inventories the reference project of tests/Fixtures/sbom, a project whose locks hold packages with
 * known advisories (tests/Fixtures/composer-audit), audited by an actual Composer through
 * `kcode security:scan`, and this repository itself. Needs Linux, network access to packagist.org,
 * and `composer install` and `kcode init` in this repository.
 *
 * Usage: php tests/supply-chain-real.php --composer=<file> [--kcode=<launcher>] [--spdx=<spdx.schema.json>]
 *            [--report=<directory>]
 *
 * The launcher defaults to bin/kcode; pass build/kcode.phar to test the PHAR. With --spdx the license
 * identifiers `kcode sbom` knows are compared with the enumeration of that CycloneDX schema file. With
 * --report the SBOMs and the reviews are kept in that directory for schema validation.
 */

(static function (array $argv): void {
    $options = [];
    foreach (array_slice($argv, 1) as $argument) {
        if (1 === preg_match('/\A--(composer|kcode|spdx|report)=(.+)\z/s', $argument, $match)) {
            $options[$match[1]] = $match[2];
        }
    }
    $repository = dirname(__DIR__);
    $composer = realpath($options['composer'] ?? '');
    $launcher = realpath($options['kcode'] ?? $repository . '/bin/kcode');
    $spdx = isset($options['spdx']) ? realpath($options['spdx']) : null;
    $report = isset($options['report']) ? realpath($options['report']) : null;
    if ('Linux' !== PHP_OS_FAMILY || in_array(false, [$composer, $launcher, $spdx, $report], true) || count($options) !== count($argv) - 1) {
        fwrite(STDERR, "Usage: php tests/supply-chain-real.php --composer=<file> [--kcode=<launcher>] [--spdx=<spdx.schema.json>] [--report=<directory>] (Linux)\n");
        exit(2);
    }
    $sandbox = sys_get_temp_dir() . '/kcode-supply-chain-real-' . bin2hex(random_bytes(8));
    if (! mkdir($sandbox . '/home', 0o700, true) || ! mkdir($sandbox . '/out', 0o700)) {
        throw new RuntimeException('Cannot create the sandbox.');
    }
    $sandbox = (string) realpath($sandbox);
    $out = $report ?? $sandbox . '/out';

    $checks = 0;
    $check = static function (bool $condition, string $label) use (&$checks): void {
        if (! $condition) {
            throw new RuntimeException('Supply-chain real-tool regression failed: ' . $label);
        }
        ++$checks;
        fwrite(STDOUT, 'PASS ' . $label . PHP_EOL);
    };

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     * @return array{exit: int, stdout: string, stderr: string}
     */
    $kcode = static function (string $directory, array $arguments, array $environment = []) use ($launcher): array {
        $process = proc_open(
            [PHP_BINARY, $launcher, '--no-docker', ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $directory,
            array_replace(getenv(), ['COMPOSER_ROOT_VERSION' => ''], $environment),
        );
        if (! is_resource($process)) {
            throw new RuntimeException('Cannot start kcode.');
        }
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);

        return ['exit' => proc_close($process), 'stdout' => $stdout, 'stderr' => $stderr];
    };

    /** @return array<string, mixed> */
    $decode = static function (string $file): array {
        $document = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);

        return is_array($document) ? $document : throw new RuntimeException('Not a JSON object: ' . basename($file));
    };

    /** Copies locks stored as manifest.json and lock.json into a project and its toolchain directory. */
    $project = static function (string $name, string $locks, string $toolchainLocks) use ($sandbox): string {
        $root = $sandbox . '/' . $name;
        mkdir($root . '/.kcode', 0o700, true);
        copy($locks . 'manifest.json', $root . '/composer.json');
        copy($locks . 'lock.json', $root . '/composer.lock');
        copy($toolchainLocks . 'manifest.json', $root . '/.kcode/composer.json');
        copy($toolchainLocks . 'lock.json', $root . '/.kcode/composer.lock');

        return $root;
    };

    /**
     * The scope table of a review as "packages/identified/unidentified/missing/with findings/audit" by scope.
     * @param array<string, mixed> $review
     * @return array<string, string>
     */
    $table = static function (array $review): array {
        $rows = [];
        foreach ($review['scopes'] as $scope => $row) {
            $rows[$scope] = implode('/', [
                $row['packages'], $row['license_identified'], $row['license_unidentified'], $row['license_missing'],
                $row['packages_with_findings'] ?? '-', $row['audit'],
            ]);
        }

        return $rows;
    };

    $started = hrtime(true);
    $version = '';

    try {
        // 1. The reference project: every scope, license state and relationship the inventory distinguishes.
        $reference = $project('reference', __DIR__ . '/Fixtures/sbom/', __DIR__ . '/Fixtures/sbom/toolchain-');
        $result = $kcode($reference, ['sbom', $out . '/reference.cdx.json'], ['COMPOSER_ROOT_VERSION' => 'v2.0.0']);
        $check(
            0 === $result['exit'] && $result['stdout'] === $out . "/reference.cdx.json: fixture/shop 2.0.0, 10 component(s) (6 runtime, 2 development, 3 toolchain), 12 dependency edge(s), 1 unresolved requirement(s)\n",
            'the reference project is inventoried with its scopes, dependency edges and unresolved requirement',
        );
        $sbom = $decode($out . '/reference.cdx.json');
        $check(
            [['aggregate' => 'incomplete', 'dependencies' => ['pkg:composer/fixture/logger@1.0.0']]] === ($sbom['compositions'] ?? null)
                && 11 === count($sbom['dependencies']) && 12 === array_sum(array_map(static fn (array $entry): int => count($entry['dependsOn']), $sbom['dependencies'])),
            'the SBOM states the dependency graph and declares the component with an unresolved requirement incomplete',
        );
        $result = $kcode($reference, ['security:dependencies', '--sbom=' . $out . '/reference.cdx.json', '--json=' . $out . '/reference-review.json']);
        $review = 0 === $result['exit'] ? $decode($out . '/reference-review.json') : [];
        $check(
            0 === $result['exit'] && '' === $result['stderr']
                && ['runtime' => '6/4/1/1/-/not_assessed', 'development' => '2/2/0/0/-/not_assessed', 'toolchain' => '3/3/0/0/-/not_assessed'] === $table($review)
                && null === $review['evidence'] && hash_file('sha256', $out . '/reference.cdx.json') === $review['sbom_sha256']
                && str_contains($result['stdout'], "Findings: no evidence was given, so no finding is known. That is not a clean result.\n")
                && str_contains($result['stdout'], ": 2 package(s) have no identified license.\n"),
            'the review reports identified, unidentified and missing licenses by scope and claims no finding without evidence',
        );

        // 2. Locks with known advisories, audited by the given Composer and reviewed against that evidence.
        $audited = $project('audited', __DIR__ . '/Fixtures/composer-audit/mixed/', __DIR__ . '/Fixtures/composer-audit/vulnerable/');
        $process = proc_open([PHP_BINARY, $composer, '--version', '--no-ansi'], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $sandbox, ['PATH' => dirname(PHP_BINARY) . ':/usr/bin:/bin', 'HOME' => $sandbox . '/home']);
        $banner = is_resource($process) ? (string) stream_get_contents($pipes[1]) : '';
        if (! is_resource($process) || 0 !== proc_close($process) || 1 !== preg_match('/^Composer version (\d+\.\d+\.\d+)\b/m', $banner, $match)) {
            throw new RuntimeException('Cannot read the Composer version.');
        }
        $version = $match[1];
        $entries = array_map(
            static fn (string $id): array => ['id' => $id, 'version' => $version, 'path' => $composer, 'sha256' => hash_file('sha256', $composer), 'timeout_ms' => 240_000, 'output_bytes' => 8_388_608],
            ['composer-audit', 'composer-audit-toolchain'],
        );
        $configuration = json_encode(['schema_version' => '1.0', 'required' => ['composer-audit', 'composer-audit-toolchain'], 'providers' => $entries], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $policy = json_encode(['minimum_blocking_severity' => 'high', 'schema_version' => '1.0'], JSON_THROW_ON_ERROR);
        file_put_contents($sandbox . '/configuration.json', $configuration);
        file_put_contents($sandbox . '/policy.json', $policy);
        $revision = str_repeat('a', 40);
        $result = $kcode($audited, [
            'security:scan', '--config=' . $sandbox . '/configuration.json', '--config-sha256=' . hash('sha256', $configuration),
            '--policy=' . $sandbox . '/policy.json', '--policy-sha256=' . hash('sha256', $policy),
            '--revision=' . $revision, '--source-sha256=' . hash_file('sha256', $audited . '/composer.lock'), '--state=clean',
            '--json=' . $sandbox . '/evidence.json',
        ]);
        $evidence = is_file($sandbox . '/evidence.json') ? $decode($sandbox . '/evidence.json') : [];
        $recorded = [];
        foreach ($evidence['reports'] ?? [] as $entry) {
            $recorded[$entry['provider']] = ['status' => $entry['status'], 'findings' => $entry['findings']];
        }
        $check(
            1 === $result['exit'] && 'complete' === ($recorded['composer-audit']['status'] ?? null) && 'complete' === ($recorded['composer-audit-toolchain']['status'] ?? null),
            sprintf('Composer %s audits the project and the toolchain lock and the findings block', $version),
        );
        $result = $kcode($audited, ['sbom', $out . '/audited.cdx.json']);
        $check(
            0 === $result['exit'] && str_ends_with($result['stdout'], ", 3 component(s) (2 runtime, 0 development, 2 toolchain), 3 dependency edge(s), 0 unresolved requirement(s)\n"),
            'a package both locks hold at one version is one component in two scopes',
        );
        $result = $kcode($audited, ['security:dependencies', '--sbom=' . $out . '/audited.cdx.json', '--evidence=' . $sandbox . '/evidence.json', '--json=' . $out . '/audited-review.json']);
        $review = 0 === $result['exit'] ? $decode($out . '/audited-review.json') : [];
        $attributed = [];
        foreach ($review['packages'] ?? [] as $package) {
            foreach ($package['findings'] as $finding) {
                $attributed[$package['name']][$finding['provider']][] = $finding['cve'] ?? $finding['rule'];
            }
        }
        $check(
            0 === $result['exit'] && '' === $result['stderr'] && 0 === $review['unmatched_findings']
                && ['sha256' => hash_file('sha256', $sandbox . '/evidence.json'), 'revision' => $revision, 'dirty' => false] === $review['evidence'],
            'the review names the evidence it read and every finding in it belongs to a package of the SBOM',
        );
        $check(
            ['runtime' => '2/2/0/0/2/complete', 'development' => '0/0/0/0/0/complete', 'toolchain' => '2/2/0/0/2/complete'] === $table($review),
            'the packages with findings are counted in the scope of the lock that was audited',
        );
        $check(
            ['erusev/parsedown', 'fzaninotto/faker', 'paragonie/random_compat'] === array_keys($attributed)
                && ['composer-audit', 'composer-audit-toolchain'] === array_keys($attributed['erusev/parsedown'])
                && [] === array_diff(['CVE-2018-1000162', 'CVE-2019-10905'], $attributed['erusev/parsedown']['composer-audit'])
                && [] === array_diff(['CVE-2018-1000162', 'CVE-2019-10905'], $attributed['erusev/parsedown']['composer-audit-toolchain'])
                && ['composer-audit' => ['composer-abandoned']] === $attributed['fzaninotto/faker']
                && ['composer-audit-toolchain'] === array_keys($attributed['paragonie/random_compat']),
            'advisories and the abandoned package are attributed to their packages, per audited lock',
        );
        $check(
            count($recorded['composer-audit']['findings']) + count($recorded['composer-audit-toolchain']['findings']) === array_sum(array_map(static fn (array $package): int => count($package['findings']), $review['packages'])),
            'the review holds each finding of the two audits once',
        );
        $check(
            ! str_contains((string) file_get_contents($out . '/audited-review.json'), 'title') && 1 !== preg_match('/[^\x20-\x7E\n]/', $result['stdout']),
            'the review repeats identifiers and severities only, in plain text',
        );
        $result = $kcode($reference, ['security:dependencies', '--sbom=' . $out . '/reference.cdx.json', '--evidence=' . $sandbox . '/evidence.json']);
        $check(
            2 === $result['exit'] && str_contains($result['stdout'], "The evidence holds findings for 4 package(s) the SBOM does not list in that scope: the two do not describe the same locks.\n"),
            'evidence of other locks is not accepted as the review of this SBOM',
        );

        // 3. This repository, with the locks `composer install` and `kcode init` resolved.
        if (! is_file($repository . '/composer.lock') || ! is_file($repository . '/.kcode/composer.lock')) {
            throw new RuntimeException('Run composer install and kcode init in this repository first.');
        }
        $result = $kcode($repository, ['sbom', $out . '/devkit.cdx.json']);
        $summary = trim(substr($result['stdout'], (int) strpos($result['stdout'], ': ') + 2));
        $check(0 === $result['exit'], 'DevKit inventories itself: ' . $summary);
        $result = $kcode($repository, ['security:dependencies', '--sbom=' . $out . '/devkit.cdx.json', '--json=' . $out . '/devkit-review.json']);
        $review = 0 === $result['exit'] ? $decode($out . '/devkit-review.json') : [];
        $check(
            0 === $result['exit'] && 'inventoried' === $review['toolchain'] && $review['scopes']['runtime']['packages'] === 0 && $review['scopes']['toolchain']['packages'] > 0,
            sprintf('DevKit reviews itself: no runtime package, %d development and %d toolchain packages', $review['scopes']['development']['packages'], $review['scopes']['toolchain']['packages']),
        );

        // 4. The license identifiers the generator accepts are those of the schema its output is validated against.
        if (null !== $spdx) {
            $source = (string) file_get_contents(str_ends_with($launcher, '.phar') ? 'phar://' . $launcher . '/resources/quality/sbom.php' : $repository . '/resources/quality/sbom.php');
            $known = 1 === preg_match("/<<<'IDS'\n(.*?)\n\s*IDS;/s", $source, $list) ? preg_split('/\s+/', trim($list[1])) : [];
            $listed = $decode($spdx)['enum'] ?? [];
            sort($known, SORT_STRING);
            sort($listed, SORT_STRING);
            $check([] !== $known && $known === $listed, sprintf('kcode sbom knows the %d license identifiers of the CycloneDX schema, in its spelling', count($listed)));
        }
    } finally {
        exec('rm -rf ' . escapeshellarg($sandbox));
    }
    fwrite(STDOUT, sprintf(
        "Supply-chain real-tool regression: %d checks passed (%s, Composer %s, PHP %s, %.1fs).\n",
        $checks,
        basename($launcher),
        $version,
        PHP_VERSION,
        (hrtime(true) - $started) / 1e9,
    ));
})($argv);
