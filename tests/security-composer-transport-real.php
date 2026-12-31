<?php

declare(strict_types=1);

/**
 * ADR-036 real-tool transport proof on the maintainer-authorized GitHub-hosted runner only.
 * Uses the distribution Squid binary as a disposable loopback CONNECT proxy to the public
 * Packagist advisory origins. No interception, upstream relay, credentials or TLS overrides.
 * The proof deliberately scans the benign reference locks, not the release candidate's locks.
 */

use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\RunId;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;

require __DIR__ . '/../vendor/autoload.php';

(static function (array $argv): void {
    if ('Linux' !== PHP_OS_FAMILY || 'true' !== getenv('GITHUB_ACTIONS') || 'github-hosted' !== getenv('RUNNER_ENVIRONMENT') || 6 !== count($argv)) {
        fwrite(STDERR, "This real transport proof is limited to the authorized GitHub-hosted runner.\n");
        exit(2);
    }
    [, $composer, $squid, $packageVersion, $packageDigest, $reportPath] = $argv;
    $composer = realpath($composer);
    $squid = realpath($squid);
    if (false === $composer || false === $squid || ! is_executable($composer) || ! is_executable($squid)
        || 1 !== preg_match('/\A[0-9A-Za-z.+:~_-]+\z/', $packageVersion)
        || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $packageDigest)) {
        fwrite(STDERR, "The verified runner tool paths and package identity are required.\n");
        exit(2);
    }
    $workspace = sys_get_temp_dir() . '/kcode-composer-transport-' . bin2hex(random_bytes(8));
    if (! mkdir($workspace . '/home', 0o700, true)) {
        exit(2);
    }
    $workspace = (string) realpath($workspace);
    $root = dirname(__DIR__);
    $environment = ['PATH' => dirname(PHP_BINARY) . ':/usr/bin:/bin', 'HOME' => $workspace . '/home'];
    $report = [
        'status' => 'BLOCKED',
        'php' => PHP_VERSION,
        'composer_sha256' => hash_file('sha256', $composer),
        'squid_package_version' => $packageVersion,
        'squid_package_sha256' => $packageDigest,
        'squid_sha256' => hash_file('sha256', $squid),
        'runs' => [],
        'controls' => [],
    ];
    $proxyProcess = null;
    $exit = 2;

    $check = static function (bool $condition, string $label, string $failure = 'FAIL') use (&$report): void {
        $report['controls'][$label] = $condition ? 'PASS' : $failure;
        if (! $condition) {
            $report['status'] = $failure;

            throw new RuntimeException('Proof assertion failed: ' . $label);
        }
        fwrite(STDOUT, 'PASS ' . $label . PHP_EOL);
    };

    /** @return array{exit: int, stdout: string, stderr: string} */
    $run = static function (array $command, string $directory) use ($workspace, $environment): array {
        // Write private files, not a terminal or artifact. Never print raw provider output.
        $output = $workspace . '/command.out';
        $error = $workspace . '/command.err';
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $output, 'w'], 2 => ['file', $error, 'w']], $pipes, $directory, $environment);
        if (! is_resource($process)) {
            throw new RuntimeException('Cannot start proof process.');
        }

        return ['exit' => proc_close($process), 'stdout' => (string) file_get_contents($output), 'stderr' => (string) file_get_contents($error)];
    };

    $stop = static function () use (&$proxyProcess): void {
        if (! is_resource($proxyProcess)) {
            return;
        }
        proc_terminate($proxyProcess);
        for ($i = 0; $i < 40 && proc_get_status($proxyProcess)['running']; ++$i) {
            usleep(50_000);
        }
        if (proc_get_status($proxyProcess)['running']) {
            proc_terminate($proxyProcess, 9);
        }
        proc_close($proxyProcess);
        $proxyProcess = null;
    };

    try {
        $versionResult = $run([PHP_BINARY, $composer, '--version', '--no-ansi'], $root);
        $check(0 === $versionResult['exit'] && 1 === preg_match('/^Composer version (\d+\.\d+\.\d+)\b/m', $versionResult['stdout'], $matches), 'Composer version observed', 'BLOCKED');
        $version = $matches[1];
        $report['composer_version'] = $version;
        $revision = $run(['/usr/bin/git', 'rev-parse', 'HEAD'], $root);
        $tree = $run(['/usr/bin/git', 'rev-parse', 'HEAD^{tree}'], $root);
        $check(0 === $revision['exit'] && 0 === $tree['exit'], 'candidate Git identity observed', 'BLOCKED');
        $report['revision'] = trim($revision['stdout']);
        $report['tree'] = trim($tree['stdout']);

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $check(is_resource($socket), 'ephemeral loopback port available', 'BLOCKED');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $check(is_string($address) && 1 === preg_match('/\A127\.0\.0\.1:([1-9][0-9]{0,4})\z/', $address), 'loopback endpoint bound', 'BLOCKED');
        $endpoint = 'http://' . $address;
        $log = $workspace . '/proxy-access.log';
        $configuration = <<<SQUID
            http_port {$address}
            visible_hostname kcode-advisory-proof
            acl proof_client src 127.0.0.1/32
            acl proof_connect method CONNECT
            acl proof_tls_port port 443
            acl proof_advisories dstdomain -n repo.packagist.org packagist.org
            http_access allow proof_client proof_connect proof_tls_port proof_advisories
            http_access deny all
            cache deny all
            cache_mem 0 MB
            logformat proof %rm %ru %Ss/%>Hs
            access_log stdio:{$log} proof
            cache_log {$workspace}/proxy-private.log
            pid_filename {$workspace}/proxy.pid
            coredump_dir {$workspace}
            shutdown_lifetime 0 seconds

            SQUID;
        $configPath = $workspace . '/proxy.conf';
        file_put_contents($configPath, $configuration);
        $report['proxy_config_sha256'] = hash('sha256', $configuration);
        $check(0 === $run([$squid, '-f', $configPath, '-k', 'parse'], $workspace)['exit'], 'restricted Squid configuration parsed', 'BLOCKED');
        $proxyProcess = proc_open([$squid, '-N', '-f', $configPath], [0 => ['file', '/dev/null', 'r'], 1 => ['file', $workspace . '/proxy.out', 'w'], 2 => ['file', $workspace . '/proxy.err', 'w']], $pipes, $workspace, $environment);
        $check(is_resource($proxyProcess), 'disposable proxy started', 'BLOCKED');
        $ready = false;
        for ($i = 0; $i < 100 && proc_get_status($proxyProcess)['running']; ++$i) {
            $client = @stream_socket_client('tcp://' . $address, timeout: 0.1);
            if (is_resource($client)) {
                fclose($client);
                $ready = true;

                break;
            }
            usleep(50_000);
        }
        $check($ready && proc_get_status($proxyProcess)['running'], 'private proxy listener ready', 'BLOCKED');

        // Exercise the ACL only through the local listener. The proxy must refuse both requests.
        foreach (['example.invalid:443', 'repo.packagist.org:80', '127.0.0.1:443'] as $target) {
            $client = stream_socket_client('tcp://' . $address, timeout: 2);
            $check(is_resource($client), 'local ACL probe started for ' . $target);
            stream_set_timeout($client, 5);
            fwrite($client, "CONNECT {$target} HTTP/1.1\r\nHost: {$target}\r\n\r\n");
            $line = (string) fgets($client, 256);
            fclose($client);
            $check(1 === preg_match('/\AHTTP\/1\.[01] 403\b/', $line), 'unauthorized CONNECT refused: ' . $target);
        }

        $tunnels = static function () use ($log): int {
            $count = 0;
            foreach ((array) @file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                if (! str_contains((string) $line, 'TCP_TUNNEL/200')) {
                    continue;
                }
                if (1 !== preg_match('/\ACONNECT (?:repo\.packagist\.org|packagist\.org):443 TCP_TUNNEL\/200\z/', (string) $line)) {
                    throw new RuntimeException('Unexpected successful proxy destination.');
                }
                ++$count;
            }

            return $count;
        };

        $policy = '{"minimum_blocking_severity":"high","schema_version":"1.0"}';
        $policyPath = $workspace . '/policy.json';
        file_put_contents($policyPath, $policy);
        /** @return array{findings: array, exit: int, status: string, scope: string, configuration_sha256: string, run_id: string, sha256: string} */
        $scan = static function (string $provider, string $mode, string $fixture, string $label, bool $wrongDigest = false) use ($root, $workspace, $composer, $version, $endpoint, $policy, $policyPath, $run, $reportPath, $check, &$report): array {
            $project = $workspace . '/project-' . $fixture;
            if (! is_dir($project)) {
                mkdir($project . '/.kcode', 0o700, true);
                foreach (['', '/.kcode'] as $directory) {
                    copy($root . '/tests/Fixtures/composer-audit/' . $fixture . '/manifest.json', $project . $directory . '/composer.json');
                    copy($root . '/tests/Fixtures/composer-audit/' . $fixture . '/lock.json', $project . $directory . '/composer.lock');
                }
            }
            $inventory = [];
            foreach (['composer.json', 'composer.lock', '.kcode/composer.json', '.kcode/composer.lock'] as $file) {
                $inventory[$file] = hash_file('sha256', $project . '/' . $file);
            }
            $source = hash('sha256', json_encode($inventory, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            $document = json_encode([
                'schema_version' => '1.1', 'required' => [$provider],
                'providers' => [['id' => $provider, 'version' => $version, 'path' => $composer, 'sha256' => hash_file('sha256', $composer), 'timeout_ms' => 60_000, 'output_bytes' => 4_194_304]],
                'composer_transport' => 'direct' === $mode ? ['mode' => 'direct'] : ['mode' => 'proxy', 'endpoint' => $endpoint],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $config = $workspace . '/owner.json';
            file_put_contents($config, $document);
            $digest = hash('sha256', $document);
            $evidencePath = $workspace . '/' . $provider . '-' . $fixture . ($wrongDigest ? '-denied' : '') . '.json';
            $result = $run([
                PHP_BINARY, $root . '/bin/kcode', '--no-docker', 'security:scan',
                '--config=' . $config, '--config-sha256=' . ($wrongDigest ? str_repeat('0', 64) : $digest),
                '--policy=' . $policyPath, '--policy-sha256=' . hash('sha256', $policy),
                '--revision=' . $report['revision'], '--source-sha256=' . $source, '--state=dirty',
                '--json=' . $evidencePath,
            ], $project);
            if ($wrongDigest) {
                $check(2 === $result['exit'] && ! file_exists($evidencePath), 'unapproved owner transport digest refused before evidence');

                return ['findings' => [], 'exit' => $result['exit'], 'status' => 'refused', 'scope' => '', 'configuration_sha256' => '', 'run_id' => '', 'sha256' => ''];
            }
            $check(is_file($evidencePath), $label . ' emitted bounded evidence', 'BLOCKED');
            $bytes = (string) file_get_contents($evidencePath);
            $data = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
            $context = new EvidenceContext(
                TrustedPolicyLoader::configuration($document, Sha256::from($digest)),
                TrustedPolicyLoader::policy($policy, Sha256::of($policy)),
                new ScannedSource(GitRevision::from($report['revision']), Sha256::from($source), true),
                RunId::tryFrom($data['context']['run_id']) ?? throw new RuntimeException('The evidence names no run.'),
            );
            $decision = SecurityEvidence::verify($bytes, Sha256::of($bytes), $context);
            $check(1 === count($data['reports']) && $provider === $data['reports'][0]['provider'], $label . ' exact provider identity');
            $entry = $data['reports'][0];
            $findingIds = array_map(static fn(array $finding): array => [$finding['subject'], $finding['rule'], $finding['cve']], $entry['findings']);
            $record = ['findings' => $findingIds, 'exit' => $result['exit'], 'status' => $entry['status'], 'scope' => $data['scope'], 'configuration_sha256' => $data['context']['configuration_sha256'], 'run_id' => $data['context']['run_id'], 'sha256' => hash('sha256', $bytes)];
            $report['runs'][$label] = $record + ['source_sha256' => $source, 'fixture_inventory' => $inventory, 'policy_passed' => $decision->passed];
            // Save only normalized fields, never proxy logs, raw provider responses or transport settings.
            file_put_contents($reportPath, json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
            $check($decision->passed === (0 === $result['exit']), $label . ' verified decision matches exit disposition');

            return $record;
        };

        foreach (['composer-audit', 'composer-audit-toolchain'] as $provider) {
            $before = $tunnels();
            $direct = $scan($provider, 'direct', 'vulnerable', $provider . '-direct');
            $check(1 === $direct['exit'] && 'complete' === $direct['status'], $provider . ' direct advisory retrieval complete and blocked', 2 === $direct['exit'] ? 'BLOCKED' : 'FAIL');
            $check($before === $tunnels(), $provider . ' direct did not use proxy');
            foreach ([
                ['erusev/parsedown', 'PKSA-x5pn-v2gj-rt1g', 'CVE-2019-10905'],
                ['erusev/parsedown', 'PKSA-m4n3-db3z-ggrg', 'CVE-2018-1000162'],
                ['paragonie/random_compat', 'PKSA-cncr-q695-v65g', null],
            ] as $expected) {
                $check(in_array($expected, $direct['findings'], true), $provider . ' real advisory ' . $expected[1]);
            }
            $proxied = $scan($provider, 'proxy', 'vulnerable', $provider . '-proxy');
            $check(1 === $proxied['exit'] && 'complete' === $proxied['status'], $provider . ' proxied advisory retrieval complete and blocked', 2 === $proxied['exit'] ? 'BLOCKED' : 'FAIL');
            $check($direct['findings'] === $proxied['findings'], $provider . ' direct and proxied advisory identities agree');
            $check($direct['configuration_sha256'] !== $proxied['configuration_sha256'] && $direct['scope'] !== $proxied['scope'] && $direct['run_id'] !== $proxied['run_id'], $provider . ' transport evidence is bound and fresh');
            for ($i = 0; $i < 40 && $tunnels() <= $before; ++$i) {
                usleep(50_000);
            }
            $report['runs'][$provider . '-proxy']['allowed_tunnels'] = $tunnels() - $before;
            $check($report['runs'][$provider . '-proxy']['allowed_tunnels'] > 0, $provider . ' actually used permitted CONNECT tunnel');
        }
        $before = $tunnels();
        $scan('composer-audit', 'proxy', 'vulnerable', 'unapproved-owner', true);
        $check($before === $tunnels(), 'unapproved owner digest did not start proxy connection');

        $before = $tunnels();
        $clean = $scan('composer-audit', 'proxy', 'clean', 'clean-proxy');
        $check(0 === $clean['exit'] && 'complete' === $clean['status'] && [] === $clean['findings'], 'reference clean proxy report completes', 2 === $clean['exit'] ? 'BLOCKED' : 'FAIL');
        for ($i = 0; $i < 40 && $tunnels() <= $before; ++$i) {
            usleep(50_000);
        }
        $report['runs']['clean-proxy']['allowed_tunnels'] = $tunnels() - $before;
        $check($report['runs']['clean-proxy']['allowed_tunnels'] > 0, 'clean report actually used permitted CONNECT tunnel');
        $stop();
        $closed = @stream_socket_client('tcp://' . $address, timeout: 0.2);
        $check(! is_resource($closed), 'disposable listener removed');
        $failed = $scan('composer-audit', 'proxy', 'clean', 'stopped-proxy');
        $check(2 === $failed['exit'] && 'error' === $failed['status'] && [] === $failed['findings'], 'unreachable proxy makes audit incomplete without direct fallback');
        $check($clean['sha256'] !== $failed['sha256'] && $clean['run_id'] !== $failed['run_id'], 'previous successful audit evidence was not reused');
        $report['status'] = 'PASS';
        $exit = 0;
    } catch (Throwable $failure) {
        // Never publish raw exceptions or network output; only controlled proof labels.
        $exit = 'FAIL' === $report['status'] ? 1 : 2;
        $message = $failure->getMessage();
        fwrite(STDERR, str_starts_with($message, 'Proof assertion failed: ') ? $message . PHP_EOL : "Transport proof infrastructure failed.\n");
    } finally {
        $stop();
        file_put_contents($reportPath, json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
        Workspace::remove($workspace);
    }

    exit($exit);
})($argv);
