<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\EvidenceBudgetExceededException;
use KaririCode\Devkit\Exception\EvidenceIntegrityException;
use KaririCode\Devkit\Exception\InvalidDeclaredEvidenceContextException;
use KaririCode\Devkit\Exception\InvalidEvidenceFindingException;
use KaririCode\Devkit\Exception\InvalidEvidenceInputException;
use KaririCode\Devkit\Exception\InvalidEvidenceJsonException;
use KaririCode\Devkit\Exception\InvalidEvidenceReportException;
use KaririCode\Devkit\Exception\InvalidEvidenceReportListException;
use KaririCode\Devkit\Exception\InvalidSecurityPolicyEvaluationException;
use KaririCode\Devkit\Exception\NoncanonicalEvidenceException;
use KaririCode\Devkit\Security\DeclaredContext;
use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\EvidenceContextRecord;
use KaririCode\Devkit\Security\PolicyDecision;
use KaririCode\Devkit\Security\PolicyDecisionRecord;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ReportOrigin;
use KaririCode\Devkit\Security\RunId;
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
use KaririCode\Devkit\Tests\Unit\Support\Versions;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecurityEvidence::class)]
#[CoversClass(EvidenceBudgetExceededException::class)]
#[CoversClass(EvidenceIntegrityException::class)]
#[CoversClass(InvalidDeclaredEvidenceContextException::class)]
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
#[CoversClass(InvalidSecurityPolicyEvaluationException::class)]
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

    private function revision(string $digit = 'a'): GitRevision
    {
        return GitRevision::from(str_repeat($digit, 40));
    }

    private function source(string $digit = 'b'): Sha256
    {
        return Sha256::from(str_repeat($digit, 64));
    }

    private function runId(string $digit = 'c'): RunId
    {
        return RunId::tryFrom(str_repeat($digit, 32)) ?? self::fail('A run id was refused.');
    }

    private function context(?GitRevision $revision = null, bool $dirty = false): EvidenceContext
    {
        return new EvidenceContext($this->configuration(), $this->policy(), new ScannedSource($revision ?? $this->revision(), $this->source(), $dirty), $this->runId());
    }

    private function scope(): Sha256
    {
        return SecurityEvidence::scope($this->context());
    }

    /** @param list<SecurityFinding> $findings */
    private function report(string $id = 'audit', ScanStatus $status = ScanStatus::Complete, array $findings = []): ProviderScanReport
    {
        return new ProviderScanReport(new ReportOrigin($id, Versions::of('1.0'), Sha256::from(str_repeat('a', 64)), $this->scope()), $status, $findings);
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

    private function verify(string $bytes, ?Sha256 $digest = null): PolicyDecision
    {
        return SecurityEvidence::verify($bytes, $digest ?? Sha256::of($bytes), $this->context());
    }

    /** @return array{string, string, bool, string} The revision, the source digest, whether it was dirty, and the run */
    private function declared(string $bytes): array
    {
        $context = SecurityEvidence::declaredContext($bytes);

        return [$context->source->revision->digits, $context->source->sha256->digits, $context->source->dirty, $context->runId->digits];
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
        $this->assertRejected(fn(): PolicyDecision => $this->verify($bytes . ' ', Sha256::of($bytes)));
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
        $digest = Sha256::of($bytes);
        foreach ([
            [$this->configuration(2000), $this->policy(), $this->revision(), $this->source(), false, $this->runId()],
            [$this->configuration(), $this->policy('critical'), $this->revision(), $this->source(), false, $this->runId()],
            [$this->configuration(), $this->policy(), $this->revision('d'), $this->source(), false, $this->runId()],
            [$this->configuration(), $this->policy(), $this->revision(), $this->source('d'), false, $this->runId()],
            [$this->configuration(), $this->policy(), $this->revision(), $this->source(), true, $this->runId()],
            [$this->configuration(), $this->policy(), $this->revision(), $this->source(), false, $this->runId('d')],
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
        $this->assertSame(['audit', '1.0', str_repeat('a', 64), $this->scope()->digits, ScanStatus::Complete], [$reports[0]->provider, $reports[0]->version->text, $reports[0]->sha256->digits, $reports[0]->scope->digits, $reports[0]->status]);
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
        $this->assertSame([str_repeat('a', 40), str_repeat('b', 64), false, str_repeat('c', 32)], $this->declared($this->create([$this->report()])));
        $sha256 = SecurityEvidence::create($this->context(GitRevision::from(str_repeat('d', 64)), dirty: true), []);
        $this->assertSame([str_repeat('d', 64), str_repeat('b', 64), true, str_repeat('c', 32)], $this->declared($sha256));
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
            [$encode([['sha256' => str_repeat('A', 64)] + $report]), 'Invalid provider report metadata.'],
            [$encode([['scope' => str_repeat('b', 63)] + $report]), 'Invalid provider report metadata.'],
            [$encode([['status' => 'bad'] + $report, ['provider' => 7] + $report]), 'Invalid evidence report status or findings.'],
        ];
        foreach ($cases as [$document, $message]) {
            $this->assertRefused(static fn(): array => SecurityEvidence::reports($document), $message);
        }
        $this->assertCount(2, SecurityEvidence::reports($encode([['findings' => array_fill(0, 9_999, $finding)] + $report, ['provider' => 'optional'] + $report])));
    }

    #[Test]
    public function theBytesOfAnEvidenceDocumentStayTheSame(): void
    {
        // Recorded with DevKit 1.16.0: whoever verifies evidence writes its bytes again and compares them (ADR-042).
        $this->assertSame(implode('', [
            '{"context":{"schema_version":"1.0","revision":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","source_sha256":"bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb","dirty":false,"run_id":"cccccccccccccccccccccccccccccccc",',
            '"configuration_sha256":"f1228ed249e79277874212c36d4d92442a6d2fbf1b74e0550efad3f5e30d75a6","policy_sha256":"339f60e72e3ca1fd4c19e10bf58415dfca1d4c147b21698fb0a1ff7e38f80a97"},',
            '"scope":"eb2b2de8658b14200f2b7f0d305212490488478390d1691b2b293424829eccf0","reports":[',
            '{"provider":"audit","version":"1.0","sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","scope":"eb2b2de8658b14200f2b7f0d305212490488478390d1691b2b293424829eccf0","status":"complete","findings":[',
            '{"category":"sast","confidence":"low","cve":null,"cvss_tenths":null,"cvss_vector":null,"cwe":null,"line":1,"occurrence":"case-1","provider":"audit","provider_sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",',
            '"provider_version":"1.0","rule":"rule","schema_version":"1.0","severity":"low","subject":"src/File.php","subject_kind":"source"}]},',
            '{"provider":"optional","version":"1.0","sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","scope":"eb2b2de8658b14200f2b7f0d305212490488478390d1691b2b293424829eccf0","status":"timeout","findings":[]}],',
            '"decision":{"passed":false,"reasons":["incomplete:optional:timeout"]}}',
        ]), $this->create([$this->report(findings: [$this->finding('low')]), $this->report('optional', ScanStatus::Timeout)]));
    }

    #[Test]
    #[DataProvider('policies')]
    public function theDigestOfAPolicyStaysTheSame(string $threshold, string $digest): void
    {
        $context = new EvidenceContext($this->configuration(), $this->policy($threshold), $this->context()->source, $this->runId());

        $this->assertSame($digest, EvidenceContextRecord::fields($context)['policy_sha256']);
    }

    /** @return iterable<string, array{string, string}> Recorded with DevKit 1.16.0 */
    public static function policies(): iterable
    {
        yield 'info' => ['info', 'ffe720962df92b0a478ef3df88651988ce99e78bae7beb7f396ca77c5c2b1f39'];
        yield 'low' => ['low', '89836e829a01614ecb2ba7eb05f51aa6bc28882e9277a4cf543ef24bb42e4d20'];
        yield 'medium' => ['medium', '92419e8a6fdcd910cf4e9594165bc2052b3f85279a69a1cb4e0caf6fc04c297b'];
        yield 'high' => ['high', '339f60e72e3ca1fd4c19e10bf58415dfca1d4c147b21698fb0a1ff7e38f80a97'];
        yield 'critical' => ['critical', 'a896234cb7695c5e1675b7ca9cf27e62cf37afd51c39f39e5c12d51a103b679a'];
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
        $cases = [
            [str_repeat(' ', 8_388_609), hash('sha256', str_repeat(' ', 8_388_609)), 'Evidence to verify exceeds its byte budget.'],
            [$bytes, hash('sha256', $bytes . ' '), 'Evidence does not have the expected digest.'],
            ['{', hash('sha256', '{'), 'Invalid evidence JSON.'],
            [$bytes . ' ', hash('sha256', $bytes . ' '), 'Evidence does not match recomputed canonical content.'],
            [str_replace('"dirty":false', '"dirty":true', $bytes), hash('sha256', str_replace('"dirty":false', '"dirty":true', $bytes)), 'Evidence does not match recomputed canonical content.'],
        ];
        foreach ($cases as [$document, $expected, $message]) {
            $this->assertRefused(fn(): PolicyDecision => $this->verify($document, Sha256::from($expected)), $message);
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
            [str_repeat('e', 64), str_repeat('b', 64), true, str_repeat('c', 32)],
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
    public function aMalformedDeclaredContextIsAFailureOfTheEvidence(): void
    {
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
