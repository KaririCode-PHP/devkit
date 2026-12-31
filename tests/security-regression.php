<?php

declare(strict_types=1);

/** Integration preflight after installing the official Contract. Synthetic provider only. */

use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\ExecutableAdmission;
use KaririCode\Devkit\Security\ExecutionBudget;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\FindingSet;
use KaririCode\Devkit\Security\PinnedProviderExecutor;
use KaririCode\Devkit\Security\PolicyDecision;
use KaririCode\Devkit\Security\ProviderPin;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ReportOrigin;
use KaririCode\Devkit\Security\RunId;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingReader;
use KaririCode\Devkit\Security\SecurityPolicyReader;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use KaririCode\Devkit\ValueObject\ToolVersion;

require __DIR__ . '/../vendor/autoload.php';

(static function (): void {
    if ('Linux' !== PHP_OS_FAMILY) {
        throw new RuntimeException('This preflight requires Linux.');
    }
    $checks = 0;
    $check = static function (bool $condition, string $name) use (&$checks): void {
        if (! $condition) {
            throw new RuntimeException('Regression failed: ' . $name);
        }
        ++$checks;
        fwrite(STDOUT, 'PASS ' . $name . PHP_EOL);
    };
    $reject = static function (callable $operation, string $name) use ($check): void {
        try {
            $operation();
        } catch (InvalidArgumentException) {
            $check(true, $name);

            return;
        }
        $check(false, $name);
    };
    $path = realpath(PHP_BINARY);
    if (false === $path || false === ($pin = hash_file('sha256', $path))) {
        throw new RuntimeException('Cannot resolve fixture PHP executable.');
    }
    $configuration = SecurityConfiguration::fromJson(json_encode([
        'schema_version' => '1.0', 'required' => ['fixture'], 'providers' => [[
            'id' => 'fixture', 'version' => '1.0', 'path' => $path, 'sha256' => $pin,
            'timeout_ms' => 5000, 'output_bytes' => 4096,
        ]],
    ], JSON_THROW_ON_ERROR));
    $policy = SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => 'high']);
    $revision = str_repeat('a', 40);
    $source = hash('sha256', 'synthetic source fixture');
    $run = RunId::random();
    $context = new EvidenceContext($configuration, $policy, new ScannedSource(GitRevision::from($revision), Sha256::from($source), false), $run);
    $scope = SecurityEvidence::scope($context);
    $executor = new PinnedProviderExecutor();
    $runFixture = (static fn(string $code, int $timeout = 5000, int $budget = 4096, ?string $digest = null): ExecutableAdmission|BoundedResult => $executor->execute(new ProviderPin($path, Sha256::from($digest ?? $pin), new ExecutionBudget($timeout, $budget)), ['-n', '-r', $code], __DIR__, []));
    $finding = static fn(string $severity): SecurityFinding => SecurityFindingReader::read([
        'schema_version' => '1.0', 'provider' => 'fixture', 'provider_version' => '1.0', 'provider_sha256' => $pin,
        'rule' => 'fixture-rule', 'category' => 'sast', 'subject_kind' => 'source', 'subject' => 'src/Fixture.php',
        'line' => 1, 'occurrence' => 'case-1', 'severity' => $severity, 'confidence' => 'unknown',
        'cwe' => null, 'cve' => null, 'cvss_tenths' => null, 'cvss_vector' => null,
    ]);
    // Test-only adapter: accept exactly three fixture outputs; no real provider protocol is implied.
    $adapt = static function (ExecutableAdmission|BoundedResult $result) use ($pin, $scope, $finding): ProviderScanReport {
        $status = ScanStatus::Error;
        $findings = [];
        if ($result instanceof ExecutableAdmission) {
            $status = ScanStatus::Unavailable;
        } elseif (ExecutionOutcome::Timeout === $result->outcome) {
            $status = ScanStatus::Timeout;
        } elseif (ExecutionOutcome::Completed === $result->outcome && 0 === $result->exitCode && '' === $result->stderr) {
            $status = match ($result->stdout) {
                '[]', '["high"]', '["unknown"]' => ScanStatus::Complete,
                default => ScanStatus::Inconclusive,
            };
            if ('["high"]' === $result->stdout || '["unknown"]' === $result->stdout) {
                $findings[] = $finding('["high"]' === $result->stdout ? 'high' : 'unknown');
            }
        }

        return new ProviderScanReport(new ReportOrigin('fixture', ToolVersion::tryFrom('1.0') ?? throw new LogicException('Not a version.'), Sha256::from($pin), $scope), $status, $findings);
    };
    $create = static fn(array $reports): string => SecurityEvidence::create($context, $reports);
    $verify = static fn(string $bytes, string $digest): PolicyDecision => SecurityEvidence::verify($bytes, Sha256::from($digest), $context);
    $clean = $adapt($runFixture('echo "[]";'));
    $check(ScanStatus::Complete === $clean->status, 'clean fixture admitted and executed');
    $bytes = $create([$clean]);
    $digest = hash('sha256', $bytes);
    $check($verify($bytes, $digest)->passed, 'clean evidence passes');
    foreach ([
        ['echo \'["high"]\';', ScanStatus::Complete, 'high finding'],
        ['echo \'["unknown"]\';', ScanStatus::Complete, 'unknown severity'],
        ['echo "broken";', ScanStatus::Inconclusive, 'malformed output'],
        ['echo "[]"; exit(1);', ScanStatus::Error, 'nonzero exit'],
        ['echo "[]"; fwrite(STDERR,"error");', ScanStatus::Error, 'stderr error'],
    ] as [$code, $status, $name]) {
        $report = $adapt($runFixture($code));
        $check($status === $report->status, $name . ' status');
        $failed = $create([$report]);
        $check(false === $verify($failed, hash('sha256', $failed))->passed, $name . ' blocks');
    }
    $timeout = $adapt($runFixture('usleep(2000000);', 100));
    $check(ScanStatus::Timeout === $timeout->status, 'timeout status');
    $failed = $create([$timeout]);
    $check(false === $verify($failed, hash('sha256', $failed))->passed, 'timeout blocks');
    $overflow = $runFixture('echo str_repeat("x",4097);');
    $check($overflow instanceof BoundedResult && ExecutionOutcome::OutputLimit === $overflow->outcome && '' === $overflow->stdout, 'output overflow discards partial data');
    $failed = $create([$adapt($overflow)]);
    $check(false === $verify($failed, hash('sha256', $failed))->passed, 'overflow blocks');
    $denied = $runFixture('echo "[]";', digest: str_repeat('0', 64));
    $check(ExecutableAdmission::DigestMismatch === $denied, 'wrong executable pin denied');
    $failed = $create([$adapt($denied)]);
    $check(false === $verify($failed, hash('sha256', $failed))->passed, 'denied executable blocks');
    foreach ([[], [$clean, $clean]] as $reports) {
        $failed = $create($reports);
        $check(false === $verify($failed, hash('sha256', $failed))->passed, [] === $reports ? 'missing required report blocks' : 'duplicate report blocks');
    }
    $check(2 === count(FindingSet::normalize([$finding('high'), $finding('high'), $finding('low')])), 'dedup preserves conflicting classification');
    $reject(static fn(): PolicyDecision => $verify($bytes . ' ', $digest), 'changed bytes rejected');
    $forged = str_replace('"passed":true', '"passed":false', $bytes);
    $reject(static fn(): PolicyDecision => $verify($forged, hash('sha256', $forged)), 'forged verdict rejected with new digest');
    $reject(static fn(): PolicyDecision => SecurityEvidence::verify($bytes, Sha256::from($digest), new EvidenceContext($configuration, $policy, new ScannedSource(GitRevision::from($revision), Sha256::from($source), false), RunId::random())), 'different run rejected');
    fwrite(STDOUT, sprintf("Security integration preflight: %d checks passed (%s).\n", $checks, PHP_VERSION));
})();
