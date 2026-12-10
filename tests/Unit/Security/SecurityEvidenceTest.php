<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ReportOrigin;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecurityEvidence::class)]
final class SecurityEvidenceTest extends TestCase
{
    private function configuration(int $timeout = 1000): SecurityConfiguration
    {
        $entry = ['id' => 'audit', 'version' => '1.0', 'sha256' => str_repeat('a', 64), 'path' => '/opt/audit', 'timeout_ms' => $timeout, 'output_bytes' => 1024];

        return SecurityConfiguration::fromJson(json_encode([
            'schema_version' => '1.0', 'required' => ['audit'], 'providers' => [$entry, array_replace($entry, ['id' => 'optional'])],
        ], JSON_THROW_ON_ERROR));
    }

    private function policy(string $threshold = 'high'): SecurityPolicy
    {
        return SecurityPolicy::fromArray(['schema_version' => '1.0', 'minimum_blocking_severity' => $threshold]);
    }

    private function revision(): string
    {
        return str_repeat('a', 40);
    }

    private function source(): string
    {
        return str_repeat('b', 64);
    }

    private function runId(): string
    {
        return str_repeat('c', 32);
    }

    private function scope(): string
    {
        return SecurityEvidence::scope($this->configuration(), $this->policy(), $this->revision(), $this->source(), false, $this->runId());
    }

    /** @param list<SecurityFinding> $findings */
    private function report(string $id = 'audit', ScanStatus $status = ScanStatus::Complete, array $findings = []): ProviderScanReport
    {
        return new ProviderScanReport(new ReportOrigin($id, '1.0', str_repeat('a', 64), $this->scope()), $status, $findings);
    }

    private function finding(string $severity): SecurityFinding
    {
        return SecurityFinding::fromArray([
            'schema_version' => '1.0', 'provider' => 'audit', 'provider_version' => '1.0',
            'provider_sha256' => str_repeat('a', 64), 'rule' => 'rule', 'category' => 'sast',
            'subject_kind' => 'source', 'subject' => 'src/File.php', 'line' => 1, 'occurrence' => 'case-1',
            'severity' => $severity, 'confidence' => 'low', 'cwe' => null, 'cve' => null,
            'cvss_tenths' => null, 'cvss_vector' => null,
        ]);
    }

    /** @param list<ProviderScanReport> $reports */
    private function create(array $reports): string
    {
        return SecurityEvidence::create($this->configuration(), $this->policy(), $this->revision(), $this->source(), false, $this->runId(), $reports);
    }

    /** @return array{passed: bool, reasons: list<string>} */
    private function verify(string $bytes, ?string $digest = null): array
    {
        return SecurityEvidence::verify($bytes, $digest ?? hash('sha256', $bytes), $this->configuration(), $this->policy(), $this->revision(), $this->source(), false, $this->runId());
    }

    #[Test]
    public function canonicalEvidenceIsDeterministicAndVerifiedDecisionIsRecomputed(): void
    {
        $a = $this->report(findings: [$this->finding('low'), $this->finding('medium')]);
        $b = $this->report('optional');
        $bytes = $this->create([$a, $b]);
        $this->assertSame($bytes, $this->create([$b, $this->report(findings: array_reverse($a->findings))]));
        $this->assertSame(['passed' => true, 'reasons' => []], $this->verify($bytes));
        $this->assertSame(['passed' => false, 'reasons' => ['missing:audit']], $this->verify($this->create([])));
        $this->assertFalse($this->verify($this->create([$this->report(status: ScanStatus::Timeout)]))['passed']);
        $this->assertFalse($this->verify($this->create([$this->report(findings: [$this->finding('high')])]))['passed']);
        $this->assertFalse($this->verify($this->create([$a, $a]))['passed']);
    }

    #[Test]
    public function rejectsTamperingAndNoncanonicalBytesEvenWithNewDigest(): void
    {
        $bytes = $this->create([$this->report()]);
        $this->assertRejected(fn (): array => $this->verify($bytes . ' ', hash('sha256', $bytes)));
        foreach ([
            $bytes . ' ', '{', 'null', str_replace('"dirty":false', '"dirty":false,"dirty":false', $bytes),
            str_replace('"passed":true', '"passed":false', $bytes),
            str_replace('"dirty":false', '"dirty":true', $bytes),
            str_replace('"status":"complete"', '"status":"bad"', $bytes),
        ] as $changed) {
            $this->assertRejected(fn (): array => $this->verify($changed));
        }
    }

    #[Test]
    public function expectedContextPreventsReuseUnderDifferentRevisionPolicyOrRun(): void
    {
        $bytes = $this->create([$this->report()]);
        $digest = hash('sha256', $bytes);
        foreach ([
            [$this->configuration(2000), $this->policy(), $this->revision(), $this->source(), false, $this->runId()],
            [$this->configuration(), $this->policy('critical'), $this->revision(), $this->source(), false, $this->runId()],
            [$this->configuration(), $this->policy(), str_repeat('d', 40), $this->source(), false, $this->runId()],
            [$this->configuration(), $this->policy(), $this->revision(), str_repeat('d', 64), false, $this->runId()],
            [$this->configuration(), $this->policy(), $this->revision(), $this->source(), true, $this->runId()],
            [$this->configuration(), $this->policy(), $this->revision(), $this->source(), false, str_repeat('d', 32)],
        ] as $context) {
            $this->assertRejected(fn (): array => SecurityEvidence::verify($bytes, $digest, ...$context));
        }
    }

    #[Test]
    public function rejectsOversizedEvidenceAndFindingCounts(): void
    {
        $this->assertRejected(fn (): array => $this->verify(str_repeat(' ', 8_388_609)));
        $this->assertRejected(fn (): string => $this->create(array_fill(0, 65, $this->report())));
        $this->assertRejected(fn (): string => $this->create([
            $this->report(findings: array_fill(0, 10_000, $this->finding('low'))),
            $this->report(findings: [$this->finding('low')]),
        ]));
    }

    #[Test]
    public function refusesReportsThatAreNotAList(): void
    {
        // A caller the PHPDoc does not bind: report 0 is missing. The policy engine refuses it.
        $this->assertRejected(fn (): string => SecurityEvidence::create($this->configuration(), $this->policy(), $this->revision(), $this->source(), false, $this->runId(), [1 => $this->report()]));
    }

    #[Test]
    public function readsBackTheReportsAnEvidenceDocumentRecords(): void
    {
        $bytes = $this->create([
            $this->report('optional', ScanStatus::Timeout),
            $this->report(findings: [$this->finding('medium'), $this->finding('low')]),
        ]);
        $reports = SecurityEvidence::reports($bytes);

        $this->assertCount(2, $reports);
        $this->assertSame(['audit', '1.0', str_repeat('a', 64), $this->scope(), ScanStatus::Complete], [$reports[0]->provider, $reports[0]->version, $reports[0]->sha256, $reports[0]->scope, $reports[0]->status]);
        $this->assertSame(['low', 'medium'], array_map(static fn (SecurityFinding $finding): mixed => $finding->toArray()['severity'], $reports[0]->findings));
        $this->assertSame(['optional', ScanStatus::Timeout, []], [$reports[1]->provider, $reports[1]->status, $reports[1]->findings]);
        $this->assertSame($bytes, $this->create($reports));
        $this->assertSame([], SecurityEvidence::reports($this->create([])));
    }

    #[Test]
    public function doesNotReadReportsFromADocumentItCannotTrust(): void
    {
        $bytes = $this->create([$this->report(findings: [$this->finding('low')])]);
        $record = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        $this->assertIsArray($record);
        $finding = $record['reports'][0]['findings'][0];
        foreach ([
            str_repeat(' ', 8_388_609), '{', 'null', '[]', '{"reports":"none"}', '{"reports":{"audit":{}}}', '{"reports":["audit"]}',
            json_encode(['reports' => array_fill(0, 65, $record['reports'][0])], JSON_THROW_ON_ERROR),
            json_encode(['reports' => [array_diff_key($record['reports'][0], ['findings' => true])]], JSON_THROW_ON_ERROR),
            json_encode(['reports' => [['findings' => ['first' => $finding]] + $record['reports'][0]]], JSON_THROW_ON_ERROR),
            json_encode(['reports' => [['findings' => ['low']] + $record['reports'][0]]], JSON_THROW_ON_ERROR),
            json_encode(['reports' => [['findings' => [[0 => 'low']]] + $record['reports'][0]]], JSON_THROW_ON_ERROR),
            json_encode(['reports' => [['findings' => [['severity' => 'severe'] + $finding]] + $record['reports'][0]]], JSON_THROW_ON_ERROR),
            json_encode(['reports' => [['provider' => 7] + $record['reports'][0]]], JSON_THROW_ON_ERROR),
            json_encode(['reports' => [['status' => 'bad'] + $record['reports'][0]]], JSON_THROW_ON_ERROR),
            json_encode(['reports' => [['findings' => array_fill(0, 10_001, $finding)] + $record['reports'][0]]], JSON_THROW_ON_ERROR),
        ] as $document) {
            $this->assertRejected(static fn (): array => SecurityEvidence::reports($document));
        }
    }

    #[Test]
    public function readsTheContextAnEvidenceDocumentDeclares(): void
    {
        $this->assertSame(
            ['revision' => $this->revision(), 'source_sha256' => $this->source(), 'dirty' => false, 'run_id' => $this->runId()],
            SecurityEvidence::declaredContext($this->create([$this->report()])),
        );
        $sha256 = SecurityEvidence::create($this->configuration(), $this->policy(), str_repeat('d', 64), $this->source(), true, $this->runId(), []);
        $this->assertSame([str_repeat('d', 64), true], [SecurityEvidence::declaredContext($sha256)['revision'], SecurityEvidence::declaredContext($sha256)['dirty']]);
    }

    #[Test]
    public function doesNotReadAContextThatIsMissingOrMalformed(): void
    {
        $record = json_decode($this->create([$this->report()]), true, 16, JSON_THROW_ON_ERROR);
        $this->assertIsArray($record);
        $context = $record['context'];
        $this->assertIsArray($context);
        foreach ([
            str_repeat(' ', 8_388_609), '{', 'null', '[]', '{"context":"none"}',
            json_encode(['context' => array_diff_key($context, ['revision' => true])], JSON_THROW_ON_ERROR),
            json_encode(['context' => ['revision' => 'HEAD'] + $context], JSON_THROW_ON_ERROR),
            json_encode(['context' => ['revision' => str_repeat('a', 41)] + $context], JSON_THROW_ON_ERROR),
            json_encode(['context' => ['source_sha256' => str_repeat('b', 40)] + $context], JSON_THROW_ON_ERROR),
            json_encode(['context' => ['dirty' => 'false'] + $context], JSON_THROW_ON_ERROR),
            json_encode(['context' => ['dirty' => 0] + $context], JSON_THROW_ON_ERROR),
            json_encode(['context' => ['run_id' => str_repeat('c', 31)] + $context], JSON_THROW_ON_ERROR),
            json_encode(['context' => ['run_id' => 7] + $context], JSON_THROW_ON_ERROR),
        ] as $document) {
            $this->assertRejected(static fn (): array => SecurityEvidence::declaredContext($document));
        }
    }

    private function assertRejected(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Invalid evidence was admitted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }
    }
}
