<?php

declare(strict_types=1);

use KaririCode\Devkit\Security\BoundedExecutor;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\ExecutionBudget;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\ExecutionPlan;
use KaririCode\Devkit\Security\PinnedProviderExecutor;
use KaririCode\Devkit\Security\PolicyDecision;
use KaririCode\Devkit\Security\PolicyReason;
use KaririCode\Devkit\Security\RunId;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanResult;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityFindingReader;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityProviderAdapter;
use KaririCode\Devkit\Security\Severity;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;

require __DIR__ . '/../vendor/autoload.php';

(static function (): void {
    $checks = 0;
    $check = static function (bool $condition, string $label) use (&$checks): void {
        if (! $condition) {
            throw new RuntimeException('Orchestrator regression failed: ' . $label);
        }
        ++$checks;
        fwrite(STDOUT, 'PASS ' . $label . PHP_EOL);
    };
    $reject = static function (callable $call, string $label) use ($check): void {
        try {
            $call();
        } catch (InvalidArgumentException) {
            $check(true, $label);

            return;
        }
        $check(false, $label);
    };
    $path = realpath(PHP_BINARY);
    if (false === $path || false === ($pin = hash_file('sha256', $path))) {
        throw new RuntimeException('Cannot resolve fixture executable.');
    }
    $configurationBytes = static fn(string $digest, int $timeout = 5000, int $output = 4096): string => json_encode([
        'schema_version' => '1.0', 'required' => ['fixture'], 'providers' => [[
            'id' => 'fixture', 'version' => '1.0', 'path' => $path, 'sha256' => $digest,
            'timeout_ms' => $timeout, 'output_bytes' => $output,
        ]],
    ], JSON_THROW_ON_ERROR);
    $load = static fn(string $bytes): SecurityConfiguration => TrustedPolicyLoader::configuration($bytes, Sha256::of($bytes));
    $bytes = $configurationBytes($pin);
    $config = $load($bytes);
    $policyBytes = '{"minimum_blocking_severity":"high","schema_version":"1.0"}';
    $policy = TrustedPolicyLoader::policy($policyBytes, Sha256::of($policyBytes));
    $check(Severity::High === $policy->minimumBlockingSeverity && ['fixture'] === $config->required, 'anchored owner documents admitted');
    $reject(static fn(): SecurityConfiguration => TrustedPolicyLoader::configuration($bytes, Sha256::from(str_repeat('0', 64))), 'configuration digest mismatch');
    $reject(static fn(): SecurityPolicy => TrustedPolicyLoader::policy($policyBytes, Sha256::from(str_repeat('0', 64))), 'policy digest mismatch');
    foreach ([$policyBytes . "\n", '{"minimum_blocking_severity":"low","minimum_blocking_severity":"high","schema_version":"1.0"}', '{"minimum_blocking_severity":"unknown","schema_version":"1.0"}', '{"minimum_blocking_severity":"high","schema_version":"1.0","allow":true}', '[]', str_repeat(' ', 65537)] as $i => $invalid) {
        $reject(static fn(): SecurityPolicy => TrustedPolicyLoader::policy($invalid, Sha256::of($invalid)), 'invalid policy ' . $i);
    }
    $fixture = static fn(string $code, string $id = 'fixture', bool $wrongOrigin = false): SecurityProviderAdapter => new class ($code, $id, $pin, $wrongOrigin) implements SecurityProviderAdapter {
        public int $normalized = 0;

        public function __construct(private readonly string $code, private readonly string $provider, private readonly string $pin, private readonly bool $wrongOrigin) {}

        public function id(): string
        {
            return $this->provider;
        }

        public function arguments(): array
        {
            return ['-n', '-r', $this->code];
        }

        public function normalize(BoundedResult $result): array
        {
            ++$this->normalized;
            if (0 !== $result->exitCode || '' !== $result->stderr || ! in_array($result->stdout, ['[]', '["high"]'], true)) {
                throw new RuntimeException('Synthetic invalid output.');
            }
            if ('[]' === $result->stdout) {
                return [];
            }

            return [SecurityFindingReader::read([
                'schema_version' => '1.0', 'provider' => $this->wrongOrigin ? 'other' : $this->provider,
                'provider_version' => '1.0', 'provider_sha256' => $this->pin, 'rule' => 'fixture-rule', 'category' => 'sast',
                'subject_kind' => 'source', 'subject' => 'src/Fixture.php', 'line' => 1, 'occurrence' => 'case-1',
                'severity' => 'high', 'confidence' => 'unknown', 'cwe' => null, 'cve' => null, 'cvss_tenths' => null, 'cvss_vector' => null,
            ])];
        }
    };
    $orchestrator = new SecurityOrchestrator();
    $revision = str_repeat('a', 40);
    $source = hash('sha256', 'synthetic source');
    $run = static fn(array $adapters, $configuration = null): ScanResult => $orchestrator->run($configuration ?? $config, $policy, new ScannedSource(GitRevision::from($revision), Sha256::from($source), false), new ExecutionPlan(__DIR__, $adapters));
    $reasons = static fn(ScanResult $result): array => array_map(static fn(PolicyReason $reason): string => $reason->text(), $result->decision->reasons);
    $clean = $run([$fixture('echo "[]";')]);
    $check($clean->decision->passed, 'clean pipeline passes');
    $check($clean->decision == SecurityEvidence::verify($clean->evidence, $clean->evidenceSha256, new EvidenceContext($config, $policy, new ScannedSource(GitRevision::from($revision), Sha256::from($source), false), $clean->runId)), 'returned evidence independently recomputes');
    $check($clean->runId->digits !== $run([$fixture('echo "[]";')])->runId->digits, 'fresh run identity');
    $check(false === $run([])->decision->passed, 'missing required adapter blocks');
    $reject(static fn(): ScanResult => $run([$fixture('echo "[]";', 'other')]), 'unregistered adapter rejected');
    $reject(static fn(): ScanResult => $run([$fixture('echo "[]";'), $fixture('echo "[]";')]), 'duplicate adapter rejected');
    foreach (['echo \'["high"]\';', 'echo "malformed";', 'echo "[]"; exit(1);', 'echo "[]"; fwrite(STDERR,"fixture-error");'] as $i => $code) {
        $result = $run([$fixture($code)]);
        $check(false === $result->decision->passed, 'blocking provider outcome ' . $i);
        $check(! str_contains($result->evidence, 'fixture-error'), 'raw stderr omitted ' . $i);
    }
    $result = $run([$fixture('echo \'["high"]\';', wrongOrigin: true)]);
    $check(in_array('finding_origin_mismatch:fixture', $reasons($result), true), 'finding origin mismatch blocks');
    $timeout = $run([$fixture('usleep(2000000);')], $load($configurationBytes($pin, 100)));
    $check(in_array('incomplete:fixture:timeout', $reasons($timeout), true), 'timeout blocks');
    $overflow = $run([$fixture('echo str_repeat("x",4097);')]);
    $check(in_array('incomplete:fixture:error', $reasons($overflow), true), 'overflow blocks');
    $denied = $run([$fixture('echo "[]";')], $load($configurationBytes(str_repeat('0', 64))));
    $check(in_array('incomplete:fixture:unavailable', $reasons($denied), true), 'wrong pin blocks');
    $reject(static fn(): PolicyDecision => SecurityEvidence::verify($clean->evidence, $clean->evidenceSha256, new EvidenceContext($config, $policy, new ScannedSource(GitRevision::from($revision), Sha256::from($source), false), RunId::random())), 'wrong run evidence rejected');
    $marker = sys_get_temp_dir() . '/kcode-cancel-' . bin2hex(random_bytes(16));
    $command = [$path, '-n', '-r', 'file_put_contents($argv[1], "ran"); echo "partial"; usleep(3000000);', '--', $marker];
    $cancelled = new BoundedExecutor(static fn(): bool => true)->execute($command, __DIR__, [], new ExecutionBudget(5000, 1024));
    $check(ExecutionOutcome::Cancelled === $cancelled->outcome && ! is_file($marker), 'pre-spawn cancellation prevents execution');

    try {
        $cancel = static function () use ($marker): bool {
            clearstatcache(true, $marker);

            return is_file($marker);
        };
        $active = new BoundedExecutor($cancel)->execute($command, __DIR__, [], new ExecutionBudget(5000, 1024));
        $check(ExecutionOutcome::Cancelled === $active->outcome && is_file($marker), 'in-flight cancellation stops running child');
        $check(null === $active->exitCode && '' === $active->stdout && '' === $active->stderr, 'cancelled output discarded');
    } finally {
        if (is_file($marker)) {
            unlink($marker);
        }
    }
    $cancelledOrchestrator = new SecurityOrchestrator(new PinnedProviderExecutor(executor: new BoundedExecutor(static fn(): bool => true)));
    $cancelledRun = $cancelledOrchestrator->run($config, $policy, new ScannedSource(GitRevision::from($revision), Sha256::from($source), false), new ExecutionPlan(__DIR__, [$fixture('echo "[]";')]));
    $check(! $cancelledRun->decision->passed && in_array('incomplete:fixture:error', $reasons($cancelledRun), true), 'cancelled required provider blocks policy');
    fwrite(STDOUT, sprintf("Security orchestrator regression: %d checks passed (%s).\n", $checks, PHP_VERSION));
})();
