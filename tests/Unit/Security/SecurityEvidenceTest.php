<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\EvidenceBudgetExceededException;
use KaririCode\Devkit\Exception\EvidenceIntegrityException;
use KaririCode\Devkit\Exception\InvalidDeclaredEvidenceContextException;
use KaririCode\Devkit\Exception\InvalidEvidenceContextException;
use KaririCode\Devkit\Exception\InvalidEvidenceFindingException;
use KaririCode\Devkit\Exception\InvalidEvidenceInputException;
use KaririCode\Devkit\Exception\InvalidEvidenceJsonException;
use KaririCode\Devkit\Exception\InvalidEvidenceReportException;
use KaririCode\Devkit\Exception\InvalidEvidenceReportListException;
use KaririCode\Devkit\Exception\NoncanonicalEvidenceException;
use KaririCode\Devkit\Security\DeclaredContext;
use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\EvidenceContextRecord;
use KaririCode\Devkit\Security\PolicyDecision;
use KaririCode\Devkit\Security\PolicyDecisionRecord;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ReportOrigin;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityConfigurationRecord;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingReader;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityPolicyReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecurityEvidence::class)]
#[CoversClass(EvidenceBudgetExceededException::class)]
#[CoversClass(EvidenceIntegrityException::class)]
#[CoversClass(InvalidDeclaredEvidenceContextException::class)]
#[CoversClass(InvalidEvidenceContextException::class)]
#[CoversClass(InvalidEvidenceFindingException::class)]
#[CoversClass(InvalidEvidenceInputException::class)]
#[CoversClass(InvalidEvidenceJsonException::class)]
#[CoversClass(InvalidEvidenceReportException::class)]
#[CoversClass(InvalidEvidenceReportListException::class)]
#[CoversClass(NoncanonicalEvidenceException::class)]
#[CoversClass(EvidenceContext::class)]
#[CoversClass(ScannedSource::class)]
#[CoversClass(DeclaredContext::class)]
#[CoversClass(PolicyDecisionRecord::class)]
#[CoversClass(EvidenceContextRecord::class)]
#[CoversClass(SecurityConfigurationRecord::class)]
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
        return SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => $threshold]);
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

    private function context(?string $revision = null, ?string $source = null, bool $dirty = false, ?string $run = null): EvidenceContext
    {
        return new EvidenceContext($this->configuration(), $this->policy(), new ScannedSource($revision ?? $this->revision(), $source ?? $this->source(), $dirty), $run ?? $this->runId());
    }

    private function scope(): string
    {
        return SecurityEvidence::scope($this->context());
    }

    /** @param list<SecurityFinding> $findings */
    private function report(string $id = 'audit', ScanStatus $status = ScanStatus::Complete, array $findings = []): ProviderScanReport
    {
        return new ProviderScanReport(new ReportOrigin($id, '1.0', str_repeat('a', 64), $this->scope()), $status, $findings);
    }

    private function finding(string $severity): SecurityFinding
    {
        return SecurityFindingReader::read([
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
        return SecurityEvidence::create($this->context(), $reports);
    }

    private function verify(string $bytes, ?string $digest = null): PolicyDecision
    {
        return SecurityEvidence::verify($bytes, $digest ?? hash('sha256', $bytes), $this->context());
    }

    /** @return array{string, string, bool, string} The revision, the source digest, whether it was dirty, and the run */
    private function declared(string $bytes): array
    {
        $context = SecurityEvidence::declaredContext($bytes);

        return [$context->source->revision, $context->source->sha256, $context->source->dirty, $context->runId];
    }

    #[Test]
    public function canonicalEvidenceIsDeterministicAndVerifiedDecisionIsRecomputed(): void
    {
        $a = $this->report(findings: [$this->finding('low'), $this->finding('medium')]);
        $b = $this->report('optional');
        $bytes = $this->create([$a, $b]);
        $this->assertSame($bytes, $this->create([$b, $this->report(findings: array_reverse($a->findings))]));
        $this->assertSame(['passed' => true, 'reasons' => []], PolicyDecisionRecord::fields($this->verify($bytes)));
        $this->assertSame(['passed' => false, 'reasons' => ['missing:audit']], PolicyDecisionRecord::fields($this->verify($this->create([]))));
        $this->assertFalse($this->verify($this->create([$this->report(status: ScanStatus::Timeout)]))->passed);
        $this->assertFalse($this->verify($this->create([$this->report(findings: [$this->finding('high')])]))->passed);
        $this->assertFalse($this->verify($this->create([$a, $a]))->passed);
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsTamperingAndNoncanonicalBytesEvenWithNewDigest(): void
    {
        $bytes = $this->create([$this->report()]);
        $this->assertRejected(fn(): PolicyDecision => $this->verify($bytes . ' ', hash('sha256', $bytes)));
        foreach ([
            $bytes . ' ', '{', 'null', str_replace('"dirty":false', '"dirty":false,"dirty":false', $bytes),
            str_replace('"passed":true', '"passed":false', $bytes),
            str_replace('"dirty":false', '"dirty":true', $bytes),
            str_replace('"status":"complete"', '"status":"bad"', $bytes),
        ] as $changed) {
            $this->assertRejected(fn(): PolicyDecision => $this->verify($changed));
        }
    }

    #[Group('fail-closed')]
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
        ] as [$configuration, $policy, $revision, $source, $dirty, $run]) {
            $this->assertRejected(static fn(): PolicyDecision => SecurityEvidence::verify($bytes, $digest, new EvidenceContext($configuration, $policy, new ScannedSource($revision, $source, $dirty), $run)));
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsOversizedEvidenceAndFindingCounts(): void
    {
        $this->assertRejected(fn(): PolicyDecision => $this->verify(str_repeat(' ', 8_388_609)));
        $this->assertRejected(fn(): string => $this->create(array_fill(0, 65, $this->report())));
        $this->assertRejected(fn(): string => $this->create([
            $this->report(findings: array_fill(0, 10_000, $this->finding('low'))),
            $this->report(findings: [$this->finding('low')]),
        ]));
    }

    #[Test]
    public function refusesReportsThatAreNotAList(): void
    {
        // A caller the PHPDoc does not bind: report 0 is missing. The policy engine refuses it.
        $this->assertRejected(fn(): string => SecurityEvidence::create($this->context(), [1 => $this->report()]));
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
        $this->assertSame(['low', 'medium'], array_map(static fn(SecurityFinding $finding): mixed => SecurityFindingRecord::fields($finding)['severity'], $reports[0]->findings));
        $this->assertSame(['optional', ScanStatus::Timeout, []], [$reports[1]->provider, $reports[1]->status, $reports[1]->findings]);
        $this->assertSame($bytes, $this->create($reports));
        $this->assertSame([], SecurityEvidence::reports($this->create([])));
    }

    #[Group('fail-closed')]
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
            $this->assertRejected(static fn(): array => SecurityEvidence::reports($document));
        }
    }

    #[Test]
    public function readsTheContextAnEvidenceDocumentDeclares(): void
    {
        $this->assertSame([$this->revision(), $this->source(), false, $this->runId()], $this->declared($this->create([$this->report()])));
        $sha256 = SecurityEvidence::create($this->context(str_repeat('d', 64), dirty: true), []);
        $this->assertSame([str_repeat('d', 64), $this->source(), true, $this->runId()], $this->declared($sha256));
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
            $this->assertRejected(static fn(): DeclaredContext => SecurityEvidence::declaredContext($document));
        }
    }

    #[Test]
    public function namesTheCheckADocumentFailsWhenItsReportsAreRead(): void
    {
        $record = json_decode($this->create([$this->report(findings: [$this->finding('low')])]), true, 16, JSON_THROW_ON_ERROR);
        $this->assertIsArray($record);
        $report = $record['reports'][0];
        $finding = $report['findings'][0];
        $encode = static fn(array $reports): string => json_encode(['reports' => $reports], JSON_THROW_ON_ERROR);
        $cases = [
            [str_repeat(' ', 8_388_609), 'Evidence byte budget exceeded.'],
            ['{', 'Invalid evidence JSON.'],
            [str_repeat('[', 17) . str_repeat(']', 17), 'Invalid evidence JSON.'],
            ['null', 'Invalid evidence reports.'],
            ['[]', 'Invalid evidence reports.'],
            ['{"reports":"none"}', 'Invalid evidence reports.'],
            ['{"reports":{"audit":{}}}', 'Invalid evidence reports.'],
            [$encode(array_fill(0, 65, $report)), 'Invalid evidence reports.'],
            [$encode(['audit']), 'Invalid evidence report.'],
            [$encode([array_diff_key($report, ['findings' => true])]), 'Invalid evidence report.'],
            [$encode([['findings' => 'none'] + $report]), 'Invalid evidence report.'],
            [$encode([['findings' => ['first' => $finding]] + $report]), 'Invalid evidence report.'],
            [$encode([['provider' => 7, 'findings' => 'none'] + $report]), 'Invalid evidence report.'],
            [$encode([['findings' => array_fill(0, 10_001, $finding)] + $report]), 'Evidence finding budget exceeded.'],
            [$encode([['findings' => array_fill(0, 10_000, $finding)] + $report, ['provider' => 'optional'] + $report]), 'Evidence finding budget exceeded.'],
            [$encode([['provider' => 7] + $report]), 'Invalid evidence report identity.'],
            [$encode([array_diff_key($report, ['scope' => true])]), 'Invalid evidence report identity.'],
            [$encode([['status' => null] + $report]), 'Invalid evidence report identity.'],
            [$encode([['provider' => 7, 'status' => 'bad'] + $report]), 'Invalid evidence report identity.'],
            [$encode([['status' => 'bad'] + $report]), 'Invalid evidence report status or findings.'],
            [$encode([['findings' => ['low']] + $report]), 'Invalid evidence finding.'],
            [$encode([['findings' => [$finding, 'low']] + $report]), 'Invalid evidence finding.'],
            [$encode([['findings' => [['low']]] + $report]), 'Invalid evidence finding key.'],
            [$encode([['findings' => [['severity' => 'severe'] + $finding, 'low']] + $report]), 'Invalid finding classification.'],
            [$encode([['provider' => 'Audit'] + $report]), 'Invalid provider report metadata.'],
            [$encode([['status' => 'bad'] + $report, ['provider' => 7] + $report]), 'Invalid evidence report status or findings.'],
        ];
        foreach ($cases as [$document, $message]) {
            $this->assertRefused(static fn(): array => SecurityEvidence::reports($document), $message);
        }
        $this->assertCount(2, SecurityEvidence::reports($encode([['findings' => array_fill(0, 9_999, $finding)] + $report, ['provider' => 'optional'] + $report])));
    }

    #[Test]
    public function namesTheCheckAnEvidenceContextFails(): void
    {
        $bytes = $this->create([$this->report()]);
        $digest = hash('sha256', $bytes);
        foreach ([
            [str_repeat('a', 39), $this->source(), $this->runId()],
            [str_repeat('A', 40), $this->source(), $this->runId()],
            [str_repeat('a', 41), $this->source(), $this->runId()],
            [$this->revision(), str_repeat('b', 63), $this->runId()],
            [$this->revision(), $this->source(), str_repeat('c', 33)],
            [$this->revision(), $this->source(), 'C' . str_repeat('c', 31)],
        ] as [$revision, $source, $run]) {
            $this->assertRefused(fn(): string => SecurityEvidence::scope($this->context($revision, $source, run: $run)), 'Invalid evidence context.');
            $this->assertRefused(fn(): string => SecurityEvidence::create($this->context($revision, $source, run: $run), array_fill(0, 65, $this->report())), 'Invalid evidence context.');
            $this->assertRefused(fn(): PolicyDecision => SecurityEvidence::verify($bytes, $digest, $this->context($revision, $source, run: $run)), 'Invalid evidence context.');
        }
        $this->assertSame(64, \strlen(SecurityEvidence::scope($this->context(str_repeat('d', 64), dirty: true))));
    }

    #[Test]
    public function namesTheCheckEvidenceFailsWhenItIsCreated(): void
    {
        $large = SecurityFindingReader::read(['subject' => 'src/' . str_repeat('a', 1000) . '.php'] + SecurityFindingRecord::fields($this->finding('low')));
        $cases = [
            [array_fill(0, 65, $this->report()), 'Invalid evidence reports.'],
            [[$this->report(), 'report'], 'Invalid evidence report.'],
            [[$this->report(findings: array_fill(0, 10_000, $this->finding('low'))), $this->report('optional', findings: [$this->finding('low')])], 'Evidence finding budget exceeded.'],
            [[$this->report(findings: array_fill(0, 10_000, $large))], 'Evidence byte budget exceeded.'],
        ];
        foreach ($cases as [$reports, $message]) {
            $this->assertRefused(fn(): string => $this->create($reports), $message);
        }
    }

    #[Test]
    public function namesTheCheckEvidenceFailsWhenItIsVerified(): void
    {
        $bytes = $this->create([$this->report()]);
        $digest = hash('sha256', $bytes);
        $cases = [
            [str_repeat(' ', 8_388_609), hash('sha256', str_repeat(' ', 8_388_609)), 'Evidence to verify exceeds its byte budget.'],
            [$bytes, strtoupper($digest), 'Expected evidence digest is not a lower-case SHA-256.'],
            [$bytes, substr($digest, 1), 'Expected evidence digest is not a lower-case SHA-256.'],
            [$bytes, hash('sha256', $bytes . ' '), 'Evidence does not have the expected digest.'],
            ['{', hash('sha256', '{'), 'Invalid evidence JSON.'],
            [$bytes . ' ', hash('sha256', $bytes . ' '), 'Evidence does not match recomputed canonical content.'],
            [str_replace('"dirty":false', '"dirty":true', $bytes), hash('sha256', str_replace('"dirty":false', '"dirty":true', $bytes)), 'Evidence does not match recomputed canonical content.'],
        ];
        foreach ($cases as [$document, $expected, $message]) {
            $this->assertRefused(fn(): PolicyDecision => $this->verify($document, $expected), $message);
        }
    }

    #[Test]
    public function namesTheCheckADeclaredContextFails(): void
    {
        $record = json_decode($this->create([$this->report()]), true, 16, JSON_THROW_ON_ERROR);
        $this->assertIsArray($record);
        $context = $record['context'];
        $this->assertIsArray($context);
        foreach ([
            str_repeat(' ', 8_388_609), '{', 'null', '[]', '{"context":"none"}', '{"context":[]}',
            str_repeat('[', 17) . str_repeat(']', 17),
            json_encode(['context' => array_diff_key($context, ['dirty' => true])], JSON_THROW_ON_ERROR),
            json_encode(['context' => array_diff_key($context, ['run_id' => true])], JSON_THROW_ON_ERROR),
            json_encode(['context' => array_diff_key($context, ['source_sha256' => true])], JSON_THROW_ON_ERROR),
            json_encode(['context' => ['revision' => 7] + $context], JSON_THROW_ON_ERROR),
            json_encode(['context' => ['source_sha256' => 7] + $context], JSON_THROW_ON_ERROR),
            json_encode(['context' => ['dirty' => null] + $context], JSON_THROW_ON_ERROR),
            json_encode(['context' => ['revision' => str_repeat('A', 40)] + $context], JSON_THROW_ON_ERROR),
            json_encode(['context' => ['run_id' => str_repeat('c', 33)] + $context], JSON_THROW_ON_ERROR),
        ] as $document) {
            $this->assertRefused(static fn(): DeclaredContext => SecurityEvidence::declaredContext($document), 'Invalid evidence context.');
        }
        $this->assertSame(
            [str_repeat('e', 64), $this->source(), true, $this->runId()],
            $this->declared(json_encode(['context' => ['revision' => str_repeat('e', 64), 'dirty' => true, 'extra' => 1] + $context], JSON_THROW_ON_ERROR)),
        );
    }

    #[Test]
    public function retainsTheDecodeFailureWithoutPublishingItsDetails(): void
    {
        try {
            SecurityEvidence::reports('{');
            $this->fail('Invalid JSON was admitted.');
        } catch (InvalidEvidenceJsonException $exception) {
            $this->assertInstanceOf(Runtime::class, $exception);
            $this->assertSame(9627, $exception->getCode());
            $this->assertSame('Invalid evidence JSON.', $exception->getMessage());
            $this->assertInstanceOf(JsonException::class, $exception->getPrevious());
        }
    }

    #[Test]
    public function exposesTheByteBudgetAsTypedData(): void
    {
        try {
            SecurityEvidence::reports(str_repeat(' ', 8_388_609));
            $this->fail('Oversized evidence was admitted.');
        } catch (EvidenceBudgetExceededException $exception) {
            $this->assertInstanceOf(Runtime::class, $exception);
            $this->assertSame(9624, $exception->getCode());
            $this->assertSame(8_388_608, $exception->limit);
        }
    }

    #[Test]
    public function distinguishesInvalidCallerContextFromInvalidEvidence(): void
    {
        try {
            SecurityEvidence::scope($this->context('HEAD'));
            $this->fail('An invalid expected context was used.');
        } catch (InvalidEvidenceContextException $exception) {
            $this->assertInstanceOf(Configuration::class, $exception);
            $this->assertSame(9620, $exception->getCode());
        }

        try {
            SecurityEvidence::declaredContext('{"context":{}}');
            $this->fail('A malformed declared context was read.');
        } catch (InvalidDeclaredEvidenceContextException $exception) {
            $this->assertInstanceOf(Runtime::class, $exception);
            $this->assertSame(9621, $exception->getCode());
        }
    }

    private function assertRefused(callable $operation, string $message): void
    {
        try {
            $operation();
            $this->fail('Invalid evidence was admitted: ' . $message);
        } catch (InvalidArgumentException $exception) {
            $this->assertSame($message, $exception->getMessage());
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
