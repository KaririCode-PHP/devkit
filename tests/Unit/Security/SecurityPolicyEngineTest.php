<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityPolicyEngine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecurityPolicyEngine::class)]
#[CoversClass(SecurityPolicy::class)]
#[CoversClass(ProviderScanReport::class)]
#[CoversClass(ScanStatus::class)]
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
        return SecurityPolicy::fromArray(['schema_version' => '1.0', 'minimum_blocking_severity' => $minimum]);
    }

    /** @param list<SecurityFinding> $findings */
    private function report(string $id = 'audit', ScanStatus $status = ScanStatus::Complete, array $findings = [], string $version = '1.0', ?string $digest = null, ?string $scope = null): ProviderScanReport
    {
        return new ProviderScanReport($id, $version, $digest ?? $this->pin(), $scope ?? $this->scope(), $status, $findings);
    }

    private function finding(string $severity, string $provider = 'audit'): SecurityFinding
    {
        return SecurityFinding::fromArray([
            'schema_version' => '1.0', 'provider' => $provider, 'provider_version' => '1.0',
            'provider_sha256' => $this->pin(), 'rule' => 'rule', 'category' => 'sast',
            'subject_kind' => 'source', 'subject' => 'src/File.php', 'line' => 1, 'occurrence' => 'case-1',
            'severity' => $severity, 'confidence' => 'low', 'cwe' => null, 'cve' => null,
            'cvss_tenths' => null, 'cvss_vector' => null,
        ]);
    }

    /** @param list<ProviderScanReport> $reports @return array{passed: bool, reasons: list<string>} */
    private function evaluate(array $reports): array
    {
        return new SecurityPolicyEngine()->evaluate($this->configuration(), $this->policy(), $this->scope(), $reports);
    }

    #[Test]
    public function requiresCompleteReportsAndNeverTreatsAbsenceAsSuccess(): void
    {
        $this->assertSame(['passed' => false, 'reasons' => ['missing:audit']], $this->evaluate([]));
        foreach (ScanStatus::cases() as $status) {
            $this->assertSame(ScanStatus::Complete === $status, $this->evaluate([$this->report(status: $status)])['passed']);
        }
        $this->assertFalse($this->evaluate([$this->report(), $this->report(id: 'optional', status: ScanStatus::Timeout)])['passed']);
    }

    #[Test]
    public function severityThresholdIsInclusiveAndUnknownAlwaysBlocks(): void
    {
        $severities = ['info', 'low', 'medium', 'high', 'critical'];
        foreach ($severities as $i => $threshold) {
            $policy = $this->policy($threshold);
            foreach ($severities as $j => $severity) {
                $this->assertSame($j >= $i, $policy->blocks($severity));
            }
            $this->assertTrue($policy->blocks('unknown'));
        }
        foreach (['info', 'low', 'medium', 'high', 'critical', 'unknown'] as $severity) {
            $this->assertSame(\in_array($severity, ['info', 'low', 'medium'], true), $this->evaluate([$this->report(findings: [$this->finding($severity)])])['passed']);
        }
    }

    #[Test]
    public function rejectsDuplicateUnregisteredWrongPinAndWrongScopeReports(): void
    {
        $this->assertSame(['duplicate:audit'], $this->evaluate([$this->report(), $this->report()])['reasons']);
        $this->assertSame(['pin_mismatch:audit'], $this->evaluate([$this->report(version: '2')])['reasons']);
        $this->assertSame(['pin_mismatch:audit'], $this->evaluate([$this->report(digest: str_repeat('c', 64))])['reasons']);
        $this->assertSame(['scope_mismatch:audit'], $this->evaluate([$this->report(scope: str_repeat('c', 64))])['reasons']);
        $this->assertSame(['unregistered:unknown'], $this->evaluate([$this->report(), $this->report(id: 'unknown')])['reasons']);
        $this->assertSame(['finding_origin_mismatch:audit'], $this->evaluate([$this->report(findings: [$this->finding('low', 'optional')])])['reasons']);
    }

    #[Test]
    public function reasonsAreDeterministicAndReferencesCannotAlterReports(): void
    {
        $audit = $this->report(findings: [$this->finding('high'), $this->finding('high')]);
        $optional = $this->report(id: 'optional', status: ScanStatus::Error);
        $this->assertSame($this->evaluate([$audit, $optional]), $this->evaluate([$optional, $audit]));
        $this->assertCount(2, $this->evaluate([$audit, $optional])['reasons']);
        $finding = $this->finding('low');
        $findings = [&$finding];
        $report = $this->report(findings: $findings);
        $finding = $this->finding('high');
        $this->assertTrue($this->evaluate([$report])['passed']);
    }

    #[Test]
    public function invalidPolicyCannotBeAdmitted(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->policy('unknown');
    }

    #[Test]
    public function unknownPolicyFieldsCannotBeAdmitted(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SecurityPolicy::fromArray(['schema_version' => '1.0', 'minimum_blocking_severity' => 'high', 'allow_skips' => true]);
    }
}
