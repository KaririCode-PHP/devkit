<?php

declare(strict_types=1);

/**
 * Real-tool regression of the dependency inventory and review (`kcode sbom`, `kcode security:dependencies`)
 * and of the release admission (`kcode security:release`).
 * It inventories the reference project of tests/Fixtures/sbom, a project whose locks hold packages with
 * known advisories (tests/Fixtures/composer-audit), audited by an actual Composer through
 * `kcode security:scan`, and this repository itself. Needs Linux, network access to packagist.org,
 * and `composer install` and `kcode init` in this repository.
 *
 * Usage: php tests/supply-chain-real.php --composer=<file> [--kcode=<launcher>] [--spdx=<spdx.schema.json>]
 *            [--gh=<file> --archive=<file>] [--report=<directory>]
 *
 * The launcher defaults to bin/kcode; pass build/kcode.phar to test the PHAR. With --spdx the license
 * identifiers `kcode sbom` knows are compared with the enumeration of that CycloneDX schema file. With
 * --gh and --archive the release admission is run with that GitHub CLI executable on the release archive
 * tests/Fixtures/provenance describes, against the Sigstore trust roots: that needs network access to
 * tuf-repo-cdn.sigstore.dev and tuf-repo.github.com, and no GitHub token. With --report the SBOMs, the
 * reviews and the admission reports are kept in that directory for schema validation.
 */

(static function (array $argv): void {
    $options = [];
    foreach (array_slice($argv, 1) as $argument) {
        if (1 === preg_match('/\A--(composer|kcode|spdx|gh|archive|report)=(.+)\z/s', $argument, $match)) {
            $options[$match[1]] = $match[2];
        }
    }
    $repository = dirname(__DIR__);
    $composer = realpath($options['composer'] ?? '');
    $launcher = realpath($options['kcode'] ?? $repository . '/bin/kcode');
    $spdx = isset($options['spdx']) ? realpath($options['spdx']) : null;
    $gh = isset($options['gh']) ? realpath($options['gh']) : null;
    $archive = isset($options['archive']) ? realpath($options['archive']) : null;
    $report = isset($options['report']) ? realpath($options['report']) : null;
    if ('Linux' !== PHP_OS_FAMILY || in_array(false, [$composer, $launcher, $spdx, $gh, $archive, $report], true)
        || (null === $gh) !== (null === $archive) || count($options) !== count($argv) - 1) {
        fwrite(STDERR, "Usage: php tests/supply-chain-real.php --composer=<file> [--kcode=<launcher>] [--spdx=<spdx.schema.json>] [--gh=<file> --archive=<file>] [--report=<directory>] (Linux)\n");
        exit(2);
    }
    // The attestation of tests/Fixtures/provenance names these bytes and no others.
    if (null !== $archive && '1bbab1a7006c882dcfb729ea48dd592958b0a681b38da26692018f941955266d' !== hash_file('sha256', $archive)) {
        fwrite(STDERR, "--archive must be gh_2.106.1_linux_amd64.tar.gz of the GitHub CLI v2.106.1 release.\n");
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
    $tool = '';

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
                && 11 === count($sbom['dependencies']) && 12 === array_sum(array_map(static fn(array $entry): int => count($entry['dependsOn']), $sbom['dependencies'])),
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
            static fn(string $id): array => ['id' => $id, 'version' => $version, 'path' => $composer, 'sha256' => hash_file('sha256', $composer), 'timeout_ms' => 240_000, 'output_bytes' => 8_388_608],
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
            count($recorded['composer-audit']['findings']) + count($recorded['composer-audit-toolchain']['findings']) === array_sum(array_map(static fn(array $package): int => count($package['findings']), $review['packages'])),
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
        $runtimePackages = array_column(array_filter(
            $review['packages'] ?? [],
            static fn(array $package): bool => in_array('runtime', $package['scopes'], true),
        ), 'name');
        $check(
            0 === $result['exit'] && 'inventoried' === $review['toolchain']
                && 1 === $review['scopes']['runtime']['packages'] && ['kariricode/contract'] === $runtimePackages
                && $review['scopes']['toolchain']['packages'] > 0,
            sprintf(
                'DevKit reviews itself: kariricode/contract is the only runtime package, with %d development and %d toolchain packages',
                $review['scopes']['development']['packages'] ?? 0,
                $review['scopes']['toolchain']['packages'] ?? 0,
            ),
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

        // 5. Release admission of an attested artifact: a release archive of the GitHub CLI and its public attestation.
        if (null !== $gh && null !== $archive) {
            $fixed = ['PATH' => '/usr/bin:/bin', 'HOME' => $sandbox . '/home', 'GH_TELEMETRY' => 'false', 'GH_NO_UPDATE_NOTIFIER' => '1'];
            $process = proc_open([$gh, '--version'], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $sandbox, $fixed);
            $banner = is_resource($process) ? (string) stream_get_contents($pipes[1]) : '';
            if (! is_resource($process) || 0 !== proc_close($process) || 1 !== preg_match('/^gh version (\d+\.\d+\.\d+)\b/m', $banner, $match)) {
                throw new RuntimeException('Cannot read the GitHub CLI version.');
            }
            $tool = ', GitHub CLI ' . $match[1];
            $attested = '9171e63e7e6028db976bd064d9f65ce62c93d2ff';
            $other = str_repeat('b', 40);
            $bundle = __DIR__ . '/Fixtures/provenance/gh_2.106.1_linux_amd64.tar.gz.sigstore.json';
            $name = 'gh_2.106.1_linux_amd64.tar.gz';
            mkdir($sandbox . '/release/modified', 0o700, true);
            copy($archive, $sandbox . '/release/' . $name);
            file_put_contents($sandbox . '/release/checksums.txt', hash_file('sha256', $archive) . '  ' . $name . "\n");
            copy($archive, $sandbox . '/release/modified/' . $name);
            file_put_contents($sandbox . '/release/modified/' . $name, "\n", FILE_APPEND);
            file_put_contents($sandbox . '/release/modified/checksums.txt', hash_file('sha256', $sandbox . '/release/modified/' . $name) . '  ' . $name . "\n");
            file_put_contents($sandbox . '/release/lines.jsonl', str_repeat(trim((string) file_get_contents($bundle)) . "\n", 2));
            $signed = json_decode((string) file_get_contents($bundle), false, 64, JSON_THROW_ON_ERROR);
            $signature = (string) base64_decode($signed->dsseEnvelope->signatures[0]->sig, true);
            $signature[intdiv(strlen($signature), 2)] = chr(ord($signature[intdiv(strlen($signature), 2)]) ^ 1);
            $signed->dsseEnvelope->signatures[0]->sig = base64_encode($signature);
            file_put_contents($sandbox . '/release/forged.json', json_encode($signed, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            file_put_contents($sandbox . '/release/empty.json', '{}');

            $candidate = $project('candidate', __DIR__ . '/Fixtures/composer-audit/clean/', __DIR__ . '/Fixtures/composer-audit/clean/');
            $flawed = $project('flawed', __DIR__ . '/Fixtures/composer-audit/vulnerable/', __DIR__ . '/Fixtures/composer-audit/clean/');
            $owner = [
                'config' => $sandbox . '/configuration.json', 'config-sha256' => hash('sha256', $configuration),
                'policy' => $sandbox . '/policy.json', 'policy-sha256' => hash('sha256', $policy),
            ];
            /** Scans a project as the given revision and returns the exit status; the evidence is written to the named file. */
            $scan = static function (string $root, string $commit, string $evidence) use ($kcode, $owner): int {
                $arguments = ['security:scan', '--revision=' . $commit, '--source-sha256=' . hash_file('sha256', $root . '/composer.lock'), '--state=clean', '--json=' . $evidence];
                foreach ($owner as $option => $value) {
                    $arguments[] = '--' . $option . '=' . $value;
                }

                return $kcode($root, $arguments)['exit'];
            };
            $check(
                0 === $scan($candidate, $attested, $sandbox . '/release/evidence.json') && 0 === $scan($candidate, $other, $sandbox . '/release/other-evidence.json')
                    && 1 === $scan($flawed, $attested, $sandbox . '/release/flawed-evidence.json')
                    && 0 === $kcode($candidate, ['sbom', $out . '/candidate.cdx.json'])['exit'] && 0 === $kcode($flawed, ['sbom', $out . '/flawed.cdx.json'])['exit'],
                sprintf('Composer %s audits two release candidates, one of them with findings that block, and both are inventoried', $version),
            );
            $valid = [
                'artifact' => $sandbox . '/release/' . $name, 'checksum' => $sandbox . '/release/checksums.txt', 'provenance' => $bundle,
                'gh' => $gh, 'gh-sha256' => hash_file('sha256', $gh),
                'repository' => 'cli/cli', 'revision' => $attested, 'ref' => 'refs/heads/trunk', 'workflow' => '.github/workflows/deployment.yml',
                'sbom' => $out . '/candidate.cdx.json', 'evidence' => $sandbox . '/release/evidence.json',
                'evidence-sha256' => hash_file('sha256', $sandbox . '/release/evidence.json'),
            ] + $owner;
            $passed = [
                'artifact-integrity' => 'passed sha256-match', 'provenance' => 'passed verified', 'security-scan' => 'passed no-blocking-findings',
                'dependency-inventory' => 'passed complete', 'license-review' => 'reported all-identified',
            ];
            $printed = '';
            /**
             * Runs the release admission of the valid candidate with the given options changed.
             * @param array<string, string> $changed
             * @return array{exit: int, stdout: string, stderr: string, controls: array<string, string>, document: array<string, mixed>}
             */
            $release = static function (string $case, array $changed = []) use ($kcode, $decode, $sandbox, $out, $valid, &$printed): array {
                $file = $out . '/release-' . $case . '-admission.json';
                $arguments = ['security:release', '--json=' . $file];
                foreach (array_replace($valid, $changed) as $option => $value) {
                    $arguments[] = '--' . $option . '=' . $value;
                }
                $result = $kcode($sandbox, $arguments);
                $document = is_file($file) ? $decode($file) : [];
                $controls = [];
                foreach ($document['controls'] ?? [] as $control) {
                    $controls[$control['id']] = $control['status'] . ' ' . $control['reason'];
                }
                $printed .= $result['stdout'] . $result['stderr'] . (is_file($file) ? file_get_contents($file) : '');

                return $result + ['controls' => $controls, 'document' => $document];
            };
            $workspaces = glob(sys_get_temp_dir() . '/kcode-release-*');

            $result = $release('valid');
            $check(
                0 === $result['exit'] && '' === $result['stderr'] && $passed === $result['controls'] && 'admitted' === $result['document']['result']
                    && [
                        'revision' => $attested, 'ref' => 'refs/heads/trunk',
                        'signer' => 'https://github.com/cli/cli/.github/workflows/deployment.yml@refs/heads/trunk',
                        'run' => 'https://github.com/cli/cli/actions/runs/47232517994/attempts/1',
                    ] === $result['document']['provenance']['attested']
                    && str_contains($result['stdout'], "\nResult: admitted. Every control passed for this artifact and the expected source.\n"),
                'an attested artifact with complete evidence of its revision is admitted, and the report names the signer and the run',
            );
            $result = $release('json-lines', ['provenance' => $sandbox . '/release/lines.jsonl']);
            $check(0 === $result['exit'] && $passed === $result['controls'], 'a bundle file with one attestation for each line is read as well');

            $result = $release('modified', ['artifact' => $sandbox . '/release/modified/' . $name]);
            $check(
                1 === $result['exit'] && array_replace($passed, ['artifact-integrity' => 'failed sha256-mismatch', 'provenance' => 'failed not-verified']) === $result['controls']
                    && str_contains($result['stdout'], "\nResult: rejected. Every control was evaluated and at least one failed. Do not publish this artifact.\n")
                    && str_contains($result['stdout'], "\n  artifact-integrity: The artifact is not the file the checksum was written for."),
                'a modified artifact is rejected by its checksum and by its attestation, with advice for both',
            );
            $result = $release('modified-with-checksum', ['artifact' => $sandbox . '/release/modified/' . $name, 'checksum' => $sandbox . '/release/modified/checksums.txt']);
            $check(
                1 === $result['exit'] && array_replace($passed, ['provenance' => 'failed not-verified']) === $result['controls'] && null === $result['document']['provenance']['attested'],
                'a modified artifact with a checksum written for it is still rejected: no attestation names its bytes',
            );
            $result = $release('other-repository', ['repository' => 'cli/go-gh']);
            $check(1 === $result['exit'] && array_replace($passed, ['provenance' => 'failed not-verified']) === $result['controls'], 'an attestation of another repository is rejected');
            $result = $release('other-workflow', ['workflow' => '.github/workflows/release.yml']);
            $check(
                1 === $result['exit'] && array_replace($passed, ['provenance' => 'failed workflow-mismatch']) === $result['controls']
                    && 'https://github.com/cli/cli/.github/workflows/deployment.yml@refs/heads/trunk' === $result['document']['provenance']['attested']['signer'],
                'an attestation signed by another workflow than the expected one is rejected, and the report names the actual signer',
            );
            $result = $release('other-revision', ['revision' => $other, 'evidence' => $sandbox . '/release/other-evidence.json', 'evidence-sha256' => hash_file('sha256', $sandbox . '/release/other-evidence.json')]);
            $check(
                1 === $result['exit'] && array_replace($passed, ['provenance' => 'failed revision-mismatch']) === $result['controls']
                    && $attested === $result['document']['provenance']['attested']['revision']
                    && str_contains($result['stdout'], "\n  provenance: The attestation was issued for another source revision than --revision."),
                'an artifact attested for another revision than the expected one is rejected, with the attested revision in the report',
            );
            $result = $release('other-evidence', ['revision' => $other]);
            $check(
                2 === $result['exit'] && array_replace($passed, ['provenance' => 'failed revision-mismatch', 'security-scan' => 'incomplete evidence-revision-mismatch']) === $result['controls']
                    && null === $result['document']['evidence'],
                'evidence of another revision than the expected one does not count: the result is incomplete',
            );
            $result = $release('forged', ['provenance' => $sandbox . '/release/forged.json']);
            $forged = 1 === $result['exit'] && array_replace($passed, ['provenance' => 'failed not-verified']) === $result['controls'];
            $result = $release('no-bundle', ['provenance' => $sandbox . '/release/empty.json']);
            $check(
                $forged && 1 === $result['exit'] && array_replace($passed, ['provenance' => 'failed not-verified']) === $result['controls'],
                'an attestation with a changed signature and a file that is no Sigstore bundle are rejected',
            );
            $result = $release('flawed', ['sbom' => $out . '/flawed.cdx.json', 'evidence' => $sandbox . '/release/flawed-evidence.json', 'evidence-sha256' => hash_file('sha256', $sandbox . '/release/flawed-evidence.json')]);
            $check(
                1 === $result['exit'] && array_replace($passed, ['security-scan' => 'failed blocking-findings']) === $result['controls']
                    && $result['document']['evidence']['blocking'] > 0 && 2 === $result['document']['inventory']['scopes']['runtime']['packages_with_findings'],
                sprintf('an attested artifact whose dependency audit holds %d blocking finding(s) is rejected', $result['document']['evidence']['blocking'] ?? 0),
            );

            $result = $release('missing', ['provenance' => $sandbox . '/release/absent.json', 'sbom' => $sandbox . '/release/absent.cdx.json', 'evidence' => $sandbox . '/release/absent-evidence.json']);
            $check(
                2 === $result['exit'] && 'incomplete' === $result['document']['result']
                    && [
                        'artifact-integrity' => 'passed sha256-match', 'provenance' => 'incomplete bundle-missing', 'security-scan' => 'incomplete evidence-missing',
                        'dependency-inventory' => 'incomplete sbom-not-admitted', 'license-review' => 'incomplete sbom-not-admitted',
                    ] === $result['controls']
                    && str_contains($result['stdout'], "\nResult: incomplete. At least one control could not be evaluated. That is not an admission.\n\nWhat to do:\n  provenance: No attestation was read."),
                'a candidate without attestation, evidence and SBOM is incomplete, never admitted, and each missing input is named',
            );
            $result = $release('other-tool', ['gh-sha256' => str_repeat('0', 64)]);
            $check(
                2 === $result['exit'] && array_replace($passed, ['provenance' => 'incomplete tool-not-admitted']) === $result['controls'],
                'a GitHub CLI executable that is not the pinned one is not started',
            );
            $check(
                '' !== $printed && 1 !== preg_match('/[^\x20-\x7E\n]/', $printed) && $workspaces === glob(sys_get_temp_dir() . '/kcode-release-*'),
                'the summaries and reports are plain text, and no working directory of the GitHub CLI is left behind',
            );
        }
    } finally {
        exec('rm -rf ' . escapeshellarg($sandbox));
    }
    fwrite(STDOUT, sprintf(
        "Supply-chain real-tool regression: %d checks passed (%s, Composer %s%s, PHP %s, %.1fs).\n",
        $checks,
        basename($launcher),
        $version,
        $tool,
        PHP_VERSION,
        (hrtime(true) - $started) / 1e9,
    ));
})($argv);
