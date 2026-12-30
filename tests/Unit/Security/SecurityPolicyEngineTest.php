<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Security\PolicyDecision;
use KaririCode\Devkit\Security\PolicyReason;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ReportOrigin;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingReader;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityPolicyEngine;
use KaririCode\Devkit\Security\SecurityPolicyReader;
use KaririCode\Devkit\Security\Severity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecurityPolicyEngine::class)]
#[CoversClass(SecurityPolicy::class)]
#[CoversClass(ProviderScanReport::class)]
#[CoversClass(ReportOrigin::class)]
#[CoversClass(ScanStatus::class)]
#[CoversClass(PolicyReason::class)]
#[CoversClass(Severity::class)]
#[CoversClass(SecurityPolicyReader::class)]
final class SecurityPolicyEngineTest extends TestCase
{
    private function pin(): string
    {
        return str_repeat('a', 64);
    }

    private function scope(): string
    {
        return str_repeat('b', 64);
    }

    private function configuration(): SecurityConfiguration
    {
        $entry = ['id' => 'audit', 'version' => '1.0', 'sha256' => $this->pin(), 'path' => '/opt/audit', 'timeout_ms' => 1000, 'output_bytes' => 1024];

        return SecurityConfiguration::fromJson(json_encode([
            'schema_version' => '1.0', 'required' => ['audit'], 'providers' => [$entry, array_replace($entry, ['id' => 'optional'])],
        ], JSON_THROW_ON_ERROR));
    }

    private function policy(string $minimum = 'high'): SecurityPolicy
    {
        return SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => $minimum]);
    }

    /** @param list<SecurityFinding> $findings */
    private function report(string $id = 'audit', ScanStatus $status = ScanStatus::Complete, array $findings = [], string $version = '1.0', ?string $digest = null, ?string $scope = null): ProviderScanReport
    {
        return new ProviderScanReport(new ReportOrigin($id, $version, $digest ?? $this->pin(), $scope ?? $this->scope()), $status, $findings);
    }

    private function finding(string $severity, string $provider = 'audit'): SecurityFinding
    {
        return SecurityFindingReader::read([
            'schema_version' => '1.0', 'provider' => $provider, 'provider_version' => '1.0',
            'provider_sha256' => $this->pin(), 'rule' => 'rule', 'category' => 'sast',
            'subject_kind' => 'source', 'subject' => 'src/File.php', 'line' => 1, 'occurrence' => 'case-1',
            'severity' => $severity, 'confidence' => 'low', 'cwe' => null, 'cve' => null,
            'cvss_tenths' => null, 'cvss_vector' => null,
        ]);
    }

    /** @param list<ProviderScanReport> $reports */
    private function evaluate(array $reports): PolicyDecision
    {
        return new SecurityPolicyEngine()->evaluate($this->configuration(), $this->policy(), $this->scope(), $reports);
    }

    /**
     * @param list<ProviderScanReport> $reports
     * @return list<string> The text of each reason
     */
    private function reasons(array $reports): array
    {
        return array_map(static fn(PolicyReason $reason): string => $reason->text(), $this->evaluate($reports)->reasons);
    }

    #[Group('fail-closed')]
    #[Test]
    public function requiresCompleteReportsAndNeverTreatsAbsenceAsSuccess(): void
    {
        $this->assertFalse($this->evaluate([])->passed);
        $this->assertSame(['missing:audit'], $this->reasons([]));
        foreach (ScanStatus::cases() as $status) {
            $this->assertSame(ScanStatus::Complete === $status, $this->evaluate([$this->report(status: $status)])->passed);
        }
        $this->assertFalse($this->evaluate([$this->report(), $this->report(id: 'optional', status: ScanStatus::Timeout)])->passed);
    }

    #[Group('fail-closed')]
    #[Test]
    public function severityThresholdIsInclusiveAndUnknownAlwaysBlocks(): void
    {
        $severities = [Severity::Info, Severity::Low, Severity::Medium, Severity::High, Severity::Critical];
        foreach ($severities as $i => $threshold) {
            $policy = $this->policy($threshold->value);
            foreach ($severities as $j => $severity) {
                $this->assertSame($j >= $i, $policy->blocks($severity));
            }
            $this->assertTrue($policy->blocks(Severity::Unknown));
        }
        foreach (Severity::cases() as $severity) {
            $this->assertSame(
                \in_array($severity, [Severity::Info, Severity::Low, Severity::Medium], true),
                $this->evaluate([$this->report(findings: [$this->finding($severity->value)])])->passed,
            );
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsDuplicateUnregisteredWrongPinAndWrongScopeReports(): void
    {
        $this->assertSame(['duplicate:audit'], $this->reasons([$this->report(), $this->report()]));
        $this->assertSame(['pin_mismatch:audit'], $this->reasons([$this->report(version: '2')]));
        $this->assertSame(['pin_mismatch:audit'], $this->reasons([$this->report(digest: str_repeat('c', 64))]));
        $this->assertSame(['scope_mismatch:audit'], $this->reasons([$this->report(scope: str_repeat('c', 64))]));
        $this->assertSame(['unregistered:unknown'], $this->reasons([$this->report(), $this->report(id: 'unknown')]));
        $this->assertSame(['finding_origin_mismatch:audit'], $this->reasons([$this->report(findings: [$this->finding('low', 'optional')])]));
    }

    #[Test]
    public function reasonsAreDeterministicAndReferencesCannotAlterReports(): void
    {
        $audit = $this->report(findings: [$this->finding('high'), $this->finding('high')]);
        $optional = $this->report(id: 'optional', status: ScanStatus::Error);
        $this->assertEquals($this->evaluate([$audit, $optional]), $this->evaluate([$optional, $audit]));
        $this->assertCount(2, $this->evaluate([$audit, $optional])->reasons);
        $finding = $this->finding('low');
        $findings = [&$finding];
        $report = $this->report(findings: $findings);
        $this->finding('high');
        $this->assertTrue($this->evaluate([$report])->passed);
    }

    #[Test]
    public function listsEveryReasonOfEveryReportOnce(): void
    {
        $blocking = $this->finding('critical');
        $reports = [
            $this->report(status: ScanStatus::Timeout, findings: [$this->finding('low', 'optional'), $blocking], version: '2', scope: str_repeat('c', 64)),
            $this->report(findings: [$blocking, $blocking]),
            $this->report(id: 'unknown', status: ScanStatus::Error, digest: str_repeat('c', 64)),
        ];

        $this->assertSame([
            'blocking_finding:audit:' . hash('sha256', SecurityFindingRecord::canonicalJson($blocking)),
            'duplicate:audit',
            'finding_origin_mismatch:audit',
            'incomplete:audit:timeout',
            'incomplete:unknown:error',
            'pin_mismatch:audit',
            'scope_mismatch:audit',
            'unregistered:unknown',
        ], $this->reasons($reports));
        $this->assertSame(['duplicate:audit', 'finding_origin_mismatch:audit'], $this->reasons([$this->report(), $this->report(findings: [$this->finding('low', 'optional')])]));
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAnInvalidScopeOrReportList(): void
    {
        $engine = new SecurityPolicyEngine();
        $inputs = [
            ['B' . str_repeat('b', 63), []],
            [str_repeat('b', 63), []],
            [$this->scope(), [1 => $this->report()]],
            [$this->scope(), array_fill(0, 65, $this->report())],
        ];
        foreach ($inputs as [$scope, $reports]) {
            try {
                $engine->evaluate($this->configuration(), $this->policy(), $scope, $reports);
                $this->fail('Invalid policy evaluation input was admitted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('Invalid policy evaluation input.', $exception->getMessage());
            }
        }
        $this->assertFalse($engine->evaluate($this->configuration(), $this->policy(), $this->scope(), array_fill(0, 64, $this->report()))->passed);
    }

    /** @param array<int, mixed> $findings */
    #[Test]
    #[DataProvider('invalidReports')]
    public function namesTheFirstCheckAnInvalidReportFails(string $provider, string $version, string $sha256, string $scope, array $findings, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        new ProviderScanReport(new ReportOrigin($provider, $version, $sha256, $scope), ScanStatus::Complete, $findings);
    }

    /** @return iterable<string, array{string, string, string, string, array<int, mixed>, string}> */
    public static function invalidReports(): iterable
    {
        $pin = str_repeat('a', 64);
        $scope = str_repeat('b', 64);
        $metadata = 'Invalid provider report metadata.';
        yield 'empty provider' => ['', '1.0', $pin, $scope, [], $metadata];
        yield 'provider with a capital' => ['Audit', '1.0', $pin, $scope, [], $metadata];
        yield 'provider starting with a digit' => ['1audit', '1.0', $pin, $scope, [], $metadata];
        yield 'provider longer than 64 characters' => ['a' . str_repeat('b', 64), '1.0', $pin, $scope, [], $metadata];
        yield 'provider with a final line break' => ["audit\n", '1.0', $pin, $scope, [], $metadata];
        yield 'empty version' => ['audit', '', $pin, $scope, [], $metadata];
        yield 'version starting with a dot' => ['audit', '.1', $pin, $scope, [], $metadata];
        yield 'version with a space' => ['audit', '1 0', $pin, $scope, [], $metadata];
        yield 'version longer than 64 characters' => ['audit', '1' . str_repeat('0', 64), $pin, $scope, [], $metadata];
        yield 'executable digest in capitals' => ['audit', '1.0', strtoupper($pin), $scope, [], $metadata];
        yield 'short executable digest' => ['audit', '1.0', substr($pin, 1), $scope, [], $metadata];
        yield 'scope in capitals' => ['audit', '1.0', $pin, strtoupper($scope), [], $metadata];
        yield 'short scope' => ['audit', '1.0', $pin, substr($scope, 1), [], $metadata];
        yield 'findings that are not a list' => ['audit', '1.0', $pin, $scope, [1 => 'finding'], $metadata];
        yield 'metadata before findings' => ['Audit', '1.0', $pin, $scope, ['finding'], $metadata];
        yield 'a finding that is not a finding' => ['audit', '1.0', $pin, $scope, ['finding'], 'Invalid finding in provider report.'];
    }

    #[Test]
    public function holdsAtMostTheFindingBudgetAndTheLongestNames(): void
    {
        $finding = $this->finding('low');
        $long = new ProviderScanReport(new ReportOrigin('a' . str_repeat('b', 63), '1' . str_repeat('0', 63), $this->pin(), $this->scope()), ScanStatus::Complete, array_fill(0, ProviderScanReport::MAX_FINDINGS, $finding));
        $this->assertCount(ProviderScanReport::MAX_FINDINGS, $long->findings);
        $this->assertSame(['a' . str_repeat('b', 63), '1' . str_repeat('0', 63), $this->pin(), $this->scope(), ScanStatus::Complete], [$long->provider, $long->version, $long->sha256, $long->scope, $long->status]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid provider report metadata.');
        new ProviderScanReport(new ReportOrigin('audit', '1.0', $this->pin(), $this->scope()), ScanStatus::Complete, array_fill(0, ProviderScanReport::MAX_FINDINGS + 1, $finding));
    }

    #[Group('fail-closed')]
    #[Test]
    public function invalidPolicyCannotBeAdmitted(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->policy('unknown');
    }

    #[Group('fail-closed')]
    #[Test]
    public function unknownPolicyFieldsCannotBeAdmitted(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => 'high', 'allow_skips' => true]);
    }
}
