<?php

declare(strict_types=1);

/** Preflight of the Composer provider after installing the official Contract. Stand-in executable only; see security-composer-real.php. */

use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ComposerAuditAdapter;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\ExecutionPlan;
use KaririCode\Devkit\Security\PolicyReason;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanResult;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicyReader;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;

require __DIR__ . '/../vendor/autoload.php';

(static function (): void {
    $checks = 0;
    $check = static function (bool $condition, string $label) use (&$checks): void {
        if (! $condition) {
            throw new RuntimeException('Composer regression failed: ' . $label);
        }
        ++$checks;
        fwrite(STDOUT, 'PASS ' . $label . PHP_EOL);
    };
    $clean = '{"advisories":[],"abandoned":[]}';
    $vulnerable = '{"advisories":{"example/package":[{"advisoryId":"PKSA-test-1234-5678","packageName":"example/package","severity":"high","cve":"CVE-2025-12345","title":"secret-canary"}]},"abandoned":[]}';
    $abandoned = '{"advisories":[],"abandoned":{"example/package":null}}';
    $normalize = static fn(string $version, string $json, int $code = 0, string $stderr = ''): array => new ComposerAuditAdapter($version, Sha256::from(str_repeat('a', 64)), __DIR__)
        ->normalize(new BoundedResult(ExecutionOutcome::Completed, $code, $json, $stderr));
    $rejects = static function (callable $operation): bool {
        try {
            $operation();
        } catch (InvalidArgumentException|JsonException) {
            return true;
        }

        return false;
    };

    $check([] === $normalize('2.11.3', $clean), 'clean report');
    $finding = $normalize('2.11.3', $vulnerable, 1)[0];
    $check('high' === SecurityFindingRecord::fields($finding)['severity'] && 'example/package' === SecurityFindingRecord::fields($finding)['subject'], 'advisory normalized');
    $check(! str_contains(SecurityFindingRecord::canonicalJson($finding), 'secret-canary'), 'raw advisory title omitted');
    $check('unknown' === SecurityFindingRecord::fields($normalize('2.11.3', str_replace('"high"', 'null', $vulnerable), 1)[0])['severity'], 'unknown severity preserved');
    $check('composer-abandoned' === SecurityFindingRecord::fields($normalize('2.11.3', $abandoned, 1)[0])['rule'], 'abandoned package reported');
    $check([] === $normalize('2.11.3', '{"advisories":{},"abandoned":{},"filter":[],"cooldown":[]}'), 'empty optional sections');
    $check([] === $normalize('2.11.3', '', 0, "No packages - skipping audit.\n"), 'lock without packages');
    $check(1 === count($normalize('2.8.3', $abandoned, 1)) && $rejects(static fn(): array => $normalize('2.8.3', $abandoned, 2)), 'package-count exit up to 2.8.3');
    $check(1 === count($normalize('2.9.8', $abandoned, 2)) && $rejects(static fn(): array => $normalize('2.9.8', $abandoned, 1)), 'bitmask exit from 2.8.4');
    $check(1 === count($normalize('2.10.0', $abandoned, 1)) && $rejects(static fn(): array => $normalize('2.10.0', $abandoned, 2)), 'boolean exit from 2.10.0');
    foreach (['2.7.9', '3.0.0', '2.10.0-RC1'] as $version) {
        $check(! ComposerAuditAdapter::supports($version) && $rejects(static fn(): ComposerAuditAdapter => new ComposerAuditAdapter($version, Sha256::from(str_repeat('a', 64)), __DIR__)), 'unsupported version ' . $version);
    }
    $invalid = [
        'failure status without findings' => [$clean, 1, ''],
        'findings with success status' => [$vulnerable, 0, ''],
        'missing sections' => ['{}', 0, ''],
        'not JSON' => ['broken', 1, ''],
        'warning on stderr' => [$clean, 0, 'network failure'],
        'unknown exit status' => [$clean, 4, ''],
        'ignored advisories' => [str_replace('"abandoned":[]', '"abandoned":[],"ignored-advisories":{"example/package":[]}', $clean), 0, ''],
        'unreachable repositories' => ['{"advisories":[],"abandoned":[],"unreachable-repositories":["x"]}', 0, ''],
        'advisory for another package' => [str_replace('example/package","severity', 'other/package","severity', $vulnerable), 1, ''],
        'filter match' => ['{"advisories":[],"abandoned":[],"filter":{"x":[]}}', 1, ''],
        'numeric package name' => ['{"advisories":[],"abandoned":{"123":null}}', 1, ''],
    ];
    foreach ($invalid as $label => [$json, $code, $stderr]) {
        $check($rejects(static fn(): array => $normalize('2.11.3', $json, $code, $stderr)), 'rejected: ' . $label);
    }

    $root = sys_get_temp_dir() . '/kcode-composer-' . bin2hex(random_bytes(16));
    if (! mkdir($root, 0o700)) {
        throw new RuntimeException('Cannot create fixture directory.');
    }
    $root = (string) realpath($root);
    $path = $root . '/composer';
    file_put_contents($root . '/composer.json', '{}');
    file_put_contents($root . '/composer.lock', '{}');
    $policy = SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => 'info']);
    $run = static function (string $script, ?string $pin = null, int $timeoutMs = 5000, bool $toolchain = false) use ($root, $path, $policy): ScanResult {
        file_put_contents($path, "#!/bin/sh\n" . $script . "\n");
        chmod($path, 0o700);
        $pin ??= (string) hash_file('sha256', $path);
        $adapter = new ComposerAuditAdapter('2.11.3', Sha256::from($pin), $root, $toolchain);
        $config = SecurityConfiguration::fromJson(json_encode(['schema_version' => '1.0', 'required' => [$adapter->id()], 'providers' => [['id' => $adapter->id(), 'version' => '2.11.3', 'path' => $path, 'sha256' => $pin, 'timeout_ms' => $timeoutMs, 'output_bytes' => 4096]]], JSON_THROW_ON_ERROR));

        return new SecurityOrchestrator()->run($config, $policy, new ScannedSource(GitRevision::from(str_repeat('a', 40)), Sha256::from(str_repeat('b', 64)), false), new ExecutionPlan($root, [$adapter], ['COMPOSER_HOME' => $root]));
    };
    $reasons = static fn(ScanResult $result): array => array_map(static fn(PolicyReason $reason): string => $reason->text(), $result->decision->reasons);
    $print = static fn(string $json, int $code): string => "printf '%s' " . escapeshellarg($json) . "\nexit " . $code;

    try {
        $check($run($print($clean, 0))->decision->passed, 'pinned process: clean passes');
        $blocked = $run($print($vulnerable, 1));
        $check(false === $blocked->decision->passed && str_starts_with($reasons($blocked)[0], 'blocking_finding:composer-audit:'), 'pinned process: advisory blocks');
        $check(! str_contains($blocked->evidence, 'secret-canary'), 'pinned process: evidence omits the title');
        $check(['incomplete:composer-audit:error'] === $reasons($run($print('broken', 1))), 'pinned process: malformed output is incomplete');
        $check(['incomplete:composer-audit:error'] === $reasons($run($print('', 100))), 'pinned process: tool failure is incomplete');
        $check(['incomplete:composer-audit:unavailable'] === $reasons($run($print($clean, 0), str_repeat('0', 64))), 'pinned process: wrong digest is unavailable');
        $check(['incomplete:composer-audit:timeout'] === $reasons($run('exec sleep 5', null, 200)), 'pinned process: timeout is incomplete');
        $check(['incomplete:composer-audit-toolchain:error'] === $reasons($run($print($clean, 0), null, 5000, true)), 'toolchain: missing lock is incomplete');
        mkdir($root . '/.kcode', 0o700);
        file_put_contents($root . '/.kcode/composer.json', '{}');
        file_put_contents($root . '/.kcode/composer.lock', '{}');
        $toolchain = $run('test "$*" = "audit --locked --format=json --abandoned=fail --no-plugins --no-scripts --no-interaction --no-ansi --working-dir=.kcode" || exit 9' . "\n" . $print($vulnerable, 1), null, 5000, true);
        $check(str_starts_with($reasons($toolchain)[0] ?? '', 'blocking_finding:composer-audit-toolchain:') && str_contains($toolchain->evidence, '"provider":"composer-audit-toolchain"'), 'toolchain: finding is attributed to its own provider');
        file_put_contents($root . '/composer.json', '{"config":{"audit":{"ignore":["PKSA-test-1234-5678"]}}}');
        $check(['incomplete:composer-audit:error'] === $reasons($run($print($clean, 0))), 'pinned process: a manifest that can hide findings is incomplete');
        $check($run($print($clean, 0), null, 5000, true)->decision->passed, 'toolchain: unaffected by the project manifest');
        file_put_contents($root . '/composer.json', '{}');
        $pin = (string) hash_file('sha256', $path);
        unlink($path);
        $config = SecurityConfiguration::fromJson(json_encode(['schema_version' => '1.0', 'required' => ['composer-audit'], 'providers' => [['id' => 'composer-audit', 'version' => '2.11.3', 'path' => $path, 'sha256' => $pin, 'timeout_ms' => 5000, 'output_bytes' => 4096]]], JSON_THROW_ON_ERROR));
        $missing = new SecurityOrchestrator()->run($config, $policy, new ScannedSource(GitRevision::from(str_repeat('a', 40)), Sha256::from(str_repeat('b', 64)), false), new ExecutionPlan($root, [new ComposerAuditAdapter('2.11.3', Sha256::from($pin), $root)]));
        $check(['incomplete:composer-audit:unavailable'] === $reasons($missing), 'pinned process: missing tool is unavailable');
    } finally {
        foreach (['/composer', '/composer.json', '/composer.lock', '/.kcode/composer.json', '/.kcode/composer.lock'] as $file) {
            if (is_file($root . $file)) {
                unlink($root . $file);
            }
        }
        if (is_dir($root . '/.kcode')) {
            rmdir($root . '/.kcode');
        }
        rmdir($root);
    }
    fwrite(STDOUT, sprintf("Composer security preflight: %d checks passed (%s).\n", $checks, PHP_VERSION));
})();
