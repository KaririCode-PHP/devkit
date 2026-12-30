<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ReportOrigin;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanResult;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingReader;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityPolicyReader;
use KaririCode\Devkit\Security\SecurityReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecurityReport::class)]
#[CoversClass(ScanResult::class)]
final class SecurityReportTest extends TestCase
{
    private const string REVISION = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const string SOURCE = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const string DIGEST = 'cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc';
    private const string PIN = 'dddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddd';

    /** @param list<string> $reasons */
    #[Test]
    #[DataProvider('decisions')]
    public function namesTheOutcomeOfADecision(bool $passed, array $reasons, string $expected): void
    {
        $this->assertSame($expected, SecurityReport::outcome(['passed' => $passed, 'reasons' => $reasons]));
    }

    /** @return iterable<string, array{bool, list<string>, string}> */
    public static function decisions(): iterable
    {
        yield 'nothing blocks' => [true, [], 'passed'];
        yield 'findings block' => [false, ['blocking_finding:semgrep:' . self::PIN, 'blocking_finding:gitleaks:' . self::PIN], 'failed'];
        yield 'a required provider is missing' => [false, ['missing:semgrep'], 'incomplete'];
        yield 'a provider did not complete' => [false, ['incomplete:gitleaks:timeout'], 'incomplete'];
        yield 'findings block and a provider did not complete' => [false, ['blocking_finding:semgrep:' . self::PIN, 'incomplete:gitleaks:error'], 'incomplete'];
        yield 'a reason this class does not know' => [false, ['duplicate:semgrep'], 'incomplete'];
    }

    #[Test]
    public function summarizesAScanThatPassed(): void
    {
        $summary = SecurityReport::summary(
            $this->scan([$this->report('semgrep', '1.188.0'), $this->report('composer-audit', '2.8.12')], ['passed' => true, 'reasons' => []]),
            $this->policy('high'),
            ['semgrep' => '1.188.0', 'composer-audit' => '2.8.12'],
            [],
        );

        $this->assertSame(<<<'TEXT'
            Security scan of revision aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa (clean)
            Policy: a finding of severity high or higher blocks; a finding of unknown severity always blocks.

              PROVIDER                   VERSION      STATUS       FINDINGS BLOCKING
              composer-audit             2.8.12       complete            0        0
              semgrep                    1.188.0      complete            0        0

            Result: passed. Every required provider completed and no finding blocks.
            Evidence SHA-256: cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc

            TEXT, $summary);
    }

    #[Test]
    public function listsBlockingFindingsFirstAndCountsThem(): void
    {
        $reports = [
            $this->report('semgrep', '1.188.0', ScanStatus::Complete, [
                $this->source('semgrep', 'kcode.php.weak-password-hash', 'src/B.php', 9, 'medium', 'CWE-916'),
                $this->source('semgrep', 'kcode.php.eval-of-dynamic-code', 'src/B.php', 4, 'high', 'CWE-95'),
                $this->source('semgrep', 'kcode.php.eval-of-dynamic-code', 'src/A.php', 30, 'high', 'CWE-95'),
            ]),
            $this->report('gitleaks', '8.30.1', ScanStatus::Complete, [$this->source('gitleaks', 'github-pat', 'config/app.env', 2, 'unknown', null, 'secret')]),
            $this->report('composer-audit', '2.8.12', ScanStatus::Complete, [
                $this->package('composer-audit', 'PKSA-1', 'acme/http@1.2.0', 'low', 'CVE-2024-12345'),
                $this->package('composer-audit', 'PKSA-2', 'acme/http@1.2.0', 'critical', null, 'CWE-79'),
            ]),
        ];
        $decision = ['passed' => false, 'reasons' => ['blocking_finding:composer-audit:' . self::PIN, 'blocking_finding:gitleaks:' . self::PIN]];
        $summary = SecurityReport::summary($this->scan($reports, $decision, dirty: true), $this->policy('high'), ['semgrep' => '1.188.0', 'gitleaks' => '8.30.1', 'composer-audit' => '2.8.12'], []);

        $this->assertStringContainsString("Security scan of revision aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa (with uncommitted changes)\n", $summary);
        $this->assertStringContainsString(<<<'TEXT'
              composer-audit             2.8.12       complete            2        1
              gitleaks                   8.30.1       complete            1        1
              semgrep                    1.188.0      complete            3        2

            Findings: 6, of which 4 block
              BLOCK  composer-audit: PKSA-2 in package acme/http@1.2.0 (severity critical, CWE-79)
              BLOCK  gitleaks: github-pat in config/app.env:2 (severity unknown)
              BLOCK  semgrep: kcode.php.eval-of-dynamic-code in src/A.php:30 (severity high, CWE-95)
              BLOCK  semgrep: kcode.php.eval-of-dynamic-code in src/B.php:4 (severity high, CWE-95)
              allow  composer-audit: PKSA-1 in package acme/http@1.2.0 (severity low, CVE-2024-12345)
              allow  semgrep: kcode.php.weak-password-hash in src/B.php:9 (severity medium, CWE-916)

            Result: failed. 4 finding(s) block.
            Evidence SHA-256: cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc

            TEXT, $summary);
    }

    #[Test]
    public function appliesThePolicyThresholdToEveryFinding(): void
    {
        $reports = [$this->report('semgrep', '1.188.0', ScanStatus::Complete, [
            $this->source('semgrep', 'rule.info', 'src/A.php', 1, 'info', null),
            $this->source('semgrep', 'rule.unknown', 'src/A.php', 2, 'unknown', null),
            $this->source('semgrep', 'rule.high', 'src/A.php', 3, 'high', null),
        ])];
        $failed = ['passed' => false, 'reasons' => ['blocking_finding:semgrep:' . self::PIN]];

        $strict = SecurityReport::summary($this->scan($reports, $failed), $this->policy('info'), ['semgrep' => '1.188.0'], []);
        $this->assertStringContainsString("Policy: a finding of severity info or higher blocks;", $strict);
        $this->assertStringContainsString("Findings: 3, of which 3 block\n", $strict);
        $this->assertStringNotContainsString('allow  ', $strict);

        $lenient = SecurityReport::summary($this->scan($reports, $failed), $this->policy('critical'), ['semgrep' => '1.188.0'], []);
        $this->assertStringContainsString("Findings: 3, of which 1 block\n", $lenient);
        $this->assertStringContainsString("  BLOCK  semgrep: rule.unknown in src/A.php:2 (severity unknown)\n  allow  semgrep: rule.info in src/A.php:1 (severity info)\n  allow  semgrep: rule.high in src/A.php:3 (severity high)\n", $lenient);
        $this->assertStringContainsString("Result: failed. 1 finding(s) block.\n", $lenient);
    }

    #[Test]
    public function showsProvidersThatDidNotCompleteWithTheirNote(): void
    {
        $reports = [
            $this->report('semgrep', '1.188.0', ScanStatus::Timeout),
            $this->report('psalm-taint', '6.21.4', ScanStatus::Error),
            $this->report('gitleaks', '8.30.1', ScanStatus::Unavailable),
            $this->report('composer-audit', '2.8.12', ScanStatus::Complete, [$this->package('composer-audit', 'PKSA-2', 'acme/http@1.2.0', 'critical', null)]),
        ];
        $decision = ['passed' => false, 'reasons' => [
            'blocking_finding:composer-audit:' . self::PIN, 'incomplete:gitleaks:unavailable', 'incomplete:psalm-taint:error', 'incomplete:semgrep:timeout', 'missing:composer-audit-toolchain',
        ]];
        $configured = ['semgrep' => '1.188.0', 'psalm-taint' => '6.21.4', 'gitleaks' => '8.30.1', 'composer-audit' => '2.8.12', 'composer-audit-toolchain' => '2.8.12'];
        $notes = ['semgrep' => 'the scan exceeded its time limit.', 'composer-audit-toolchain' => 'required provider left out by --only; the result is incomplete.'];
        $summary = SecurityReport::summary($this->scan($reports, $decision), $this->policy('high'), $configured, $notes);

        $this->assertStringContainsString(<<<'TEXT'
              composer-audit             2.8.12       complete            1        1
              composer-audit-toolchain   2.8.12       not run             -        -
              gitleaks                   8.30.1       unavailable         -        -
              psalm-taint                6.21.4       error               -        -
              semgrep                    1.188.0      timeout             -        -

            Findings: 1, of which 1 block
              BLOCK  composer-audit: PKSA-2 in package acme/http@1.2.0 (severity critical)

            Notes:
              composer-audit-toolchain: required provider left out by --only; the result is incomplete.
              semgrep: the scan exceeded its time limit.

            Result: incomplete. 4 required or selected control(s) did not complete; 1 finding(s) block.
            Evidence SHA-256: cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc

            TEXT, $summary);
    }

    #[Test]
    public function doesNotCountTheFindingsOfAReportThatDidNotComplete(): void
    {
        $reports = [$this->report('semgrep', '1.188.0', ScanStatus::Inconclusive, [$this->source('semgrep', 'rule.high', 'src/A.php', 3, 'high', null)])];
        $summary = SecurityReport::summary($this->scan($reports, ['passed' => false, 'reasons' => ['incomplete:semgrep:inconclusive']]), $this->policy('high'), ['semgrep' => '1.188.0'], []);

        $this->assertStringContainsString("  semgrep                    1.188.0      inconclusive        -        -\n", $summary);
        $this->assertStringNotContainsString('Findings:', $summary);
        $this->assertStringContainsString("Result: incomplete. 1 required or selected control(s) did not complete; 0 finding(s) block.\n", $summary);
    }

    #[Test]
    public function listsAHundredFindingsAndPointsToTheReportsForTheRest(): void
    {
        $findings = [];
        for ($line = 1; $line <= 103; ++$line) {
            $findings[] = $this->source('semgrep', 'rule.high', 'src/A.php', $line, 'high', null);
        }
        $summary = SecurityReport::summary($this->scan([$this->report('semgrep', '1.188.0', ScanStatus::Complete, $findings)], ['passed' => false, 'reasons' => ['blocking_finding:semgrep:' . self::PIN]]), $this->policy('high'), ['semgrep' => '1.188.0'], []);

        $this->assertSame(100, substr_count($summary, "  BLOCK  "));
        $this->assertStringContainsString("  BLOCK  semgrep: rule.high in src/A.php:100 (severity high)\n  ... and 3 more, listed in the JSON and SARIF reports.\n", $summary);
        $this->assertStringContainsString("Result: failed. 103 finding(s) block.\n", $summary);
    }

    #[Test]
    public function listsExactlyAHundredFindingsWithoutPointingElsewhere(): void
    {
        $findings = [];
        for ($line = 1; $line <= 100; ++$line) {
            $findings[] = $this->source('semgrep', 'rule.low', 'src/A.php', $line, 'low', null);
        }
        $summary = SecurityReport::summary($this->scan([$this->report('semgrep', '1.188.0', ScanStatus::Complete, $findings)], ['passed' => true, 'reasons' => []]), $this->policy('high'), ['semgrep' => '1.188.0'], []);

        $this->assertSame(100, substr_count($summary, "  allow  "));
        $this->assertStringContainsString("Findings: 100, of which 0 block\n", $summary);
        $this->assertStringContainsString("  allow  semgrep: rule.low in src/A.php:100 (severity low)\n\nResult: passed.", $summary);
    }

    #[Test]
    public function showsTheLastReportOfAConfiguredProviderOnly(): void
    {
        $reports = [
            $this->report('semgrep', '1.188.0', ScanStatus::Complete, [$this->source('semgrep', 'rule.high', 'src/A.php', 1, 'high', null)]),
            $this->report('extra', '1.0', ScanStatus::Complete, [$this->source('extra', 'rule.high', 'src/A.php', 2, 'high', null)]),
            $this->report('semgrep', '1.188.0', ScanStatus::Timeout),
            $this->report('gitleaks', '8.30.1', ScanStatus::Error),
            $this->report('gitleaks', '8.30.1', ScanStatus::Complete, [$this->source('gitleaks', 'github-pat', 'config/app.env', 2, 'low', null, 'secret')]),
        ];
        $decision = ['passed' => false, 'reasons' => ['duplicate:gitleaks', 'duplicate:semgrep', 'incomplete:semgrep:timeout']];
        $summary = SecurityReport::summary($this->scan($reports, $decision), $this->policy('high'), ['semgrep' => '1.188.0', 'gitleaks' => '8.30.1'], ['extra' => 'not configured.']);

        $this->assertSame(<<<'TEXT'
            Security scan of revision aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa (clean)
            Policy: a finding of severity high or higher blocks; a finding of unknown severity always blocks.

              PROVIDER                   VERSION      STATUS       FINDINGS BLOCKING
              gitleaks                   8.30.1       complete            1        0
              semgrep                    1.188.0      timeout             -        -

            Findings: 1, of which 0 block
              allow  gitleaks: github-pat in config/app.env:2 (severity low)

            Notes:
              extra: not configured.

            Result: incomplete. 3 required or selected control(s) did not complete; 0 finding(s) block.
            Evidence SHA-256: cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc

            TEXT, $summary);
    }

    #[Test]
    public function keepsTheReportOrderOfFindingsThatSortAlike(): void
    {
        $high = $this->source('semgrep', 'rule', 'src/A.php', 1, 'high', 'CWE-95');
        $critical = $this->source('semgrep', 'rule', 'src/A.php', 1, 'critical', 'CWE-79');
        $low = $this->source('semgrep', 'rule', 'src/A.php', 1, 'low', 'CWE-20');
        $medium = $this->source('semgrep', 'rule', 'src/A.php', 1, 'medium', 'CWE-22');
        $summary = fn(array $findings): string => SecurityReport::summary($this->scan([$this->report('semgrep', '1.188.0', ScanStatus::Complete, $findings)], ['passed' => false, 'reasons' => []]), $this->policy('high'), ['semgrep' => '1.188.0'], []);

        $this->assertStringContainsString(
            "  BLOCK  semgrep: rule in src/A.php:1 (severity high, CWE-95)\n  BLOCK  semgrep: rule in src/A.php:1 (severity critical, CWE-79)\n  allow  semgrep: rule in src/A.php:1 (severity low, CWE-20)\n  allow  semgrep: rule in src/A.php:1 (severity medium, CWE-22)\n",
            $summary([$low, $high, $medium, $critical]),
        );
        $this->assertStringContainsString(
            "  BLOCK  semgrep: rule in src/A.php:1 (severity critical, CWE-79)\n  BLOCK  semgrep: rule in src/A.php:1 (severity high, CWE-95)\n  allow  semgrep: rule in src/A.php:1 (severity medium, CWE-22)\n  allow  semgrep: rule in src/A.php:1 (severity low, CWE-20)\n",
            $summary([$critical, $medium, $high, $low]),
        );
    }

    #[Test]
    public function rendersOneSarifRunPerProviderReport(): void
    {
        $first = $this->source('semgrep', 'kcode.php.weak-password-hash', 'src/B.php', 9, 'medium', 'CWE-916');
        $second = $this->source('semgrep', 'kcode.php.eval-of-dynamic-code', 'src/B.php', 4, 'high', 'CWE-95');
        $third = $this->source('semgrep', 'kcode.php.eval-of-dynamic-code', 'src/A.php', 30, 'info', null);
        $advisory = $this->package('composer-audit', 'PKSA-1', 'acme/http@1.2.0', 'unknown', 'CVE-2024-12345', 'CWE-79', 75, 'CVSS:3.1/AV:N/AC:L');
        $tool = $this->package('composer-audit-toolchain', 'PKSA-9', 'acme/tool@3.0.0', 'low', null);
        $sarif = SecurityReport::sarif($this->scan([
            $this->report('semgrep', '1.188.0', ScanStatus::Complete, [$first, $second, $third]),
            $this->report('composer-audit', '2.8.12', ScanStatus::Complete, [$advisory]),
            $this->report('composer-audit-toolchain', '2.8.12', ScanStatus::Complete, [$tool]),
            $this->report('gitleaks', '8.30.1', ScanStatus::Timeout),
        ], dirty: true), ['composer-audit' => 'composer.lock']);

        $this->assertStringEndsWith("}\n", $sarif);
        $this->assertStringContainsString("\n    \"version\": \"2.1.0\",\n", $sarif);
        $document = json_decode($sarif, true, 32, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);
        $this->assertSame(['$schema', 'version', 'runs'], array_keys($document));
        $this->assertSame('https://json.schemastore.org/sarif-2.1.0.json', $document['$schema']);
        $this->assertCount(4, $document['runs']);

        $this->assertSame([
            'tool' => ['driver' => ['name' => 'semgrep', 'version' => '1.188.0', 'rules' => [['id' => 'kcode.php.eval-of-dynamic-code'], ['id' => 'kcode.php.weak-password-hash']]]],
            'invocations' => [['executionSuccessful' => true]],
            'results' => [
                [
                    'ruleId' => 'kcode.php.weak-password-hash', 'ruleIndex' => 1, 'level' => 'warning',
                    'message' => ['text' => 'semgrep: kcode.php.weak-password-hash in src/B.php:9 (severity medium, CWE-916).'],
                    'locations' => [['physicalLocation' => ['artifactLocation' => ['uri' => 'src/B.php', 'uriBaseId' => '%SRCROOT%'], 'region' => ['startLine' => 9]]]],
                    'partialFingerprints' => ['kcodeFinding/v1' => $first->fingerprint()],
                    'properties' => ['category' => 'sast', 'severity' => 'medium', 'confidence' => 'medium', 'cwe' => 'CWE-916'],
                ],
                [
                    'ruleId' => 'kcode.php.eval-of-dynamic-code', 'ruleIndex' => 0, 'level' => 'error',
                    'message' => ['text' => 'semgrep: kcode.php.eval-of-dynamic-code in src/B.php:4 (severity high, CWE-95).'],
                    'locations' => [['physicalLocation' => ['artifactLocation' => ['uri' => 'src/B.php', 'uriBaseId' => '%SRCROOT%'], 'region' => ['startLine' => 4]]]],
                    'partialFingerprints' => ['kcodeFinding/v1' => $second->fingerprint()],
                    'properties' => ['category' => 'sast', 'severity' => 'high', 'confidence' => 'medium', 'cwe' => 'CWE-95'],
                ],
                [
                    'ruleId' => 'kcode.php.eval-of-dynamic-code', 'ruleIndex' => 0, 'level' => 'note',
                    'message' => ['text' => 'semgrep: kcode.php.eval-of-dynamic-code in src/A.php:30 (severity info).'],
                    'locations' => [['physicalLocation' => ['artifactLocation' => ['uri' => 'src/A.php', 'uriBaseId' => '%SRCROOT%'], 'region' => ['startLine' => 30]]]],
                    'partialFingerprints' => ['kcodeFinding/v1' => $third->fingerprint()],
                    'properties' => ['category' => 'sast', 'severity' => 'info', 'confidence' => 'medium'],
                ],
            ],
            'properties' => ['status' => 'complete', 'providerSha256' => self::PIN, 'revision' => self::REVISION, 'sourceSha256' => self::SOURCE, 'dirty' => true, 'evidenceSha256' => self::DIGEST],
        ], $document['runs'][0]);

        $this->assertSame([[
            'ruleId' => 'PKSA-1', 'ruleIndex' => 0, 'level' => 'error',
            'message' => ['text' => 'composer-audit: PKSA-1 in package acme/http@1.2.0 (severity unknown, CWE-79, CVE-2024-12345).'],
            'locations' => [[
                'physicalLocation' => ['artifactLocation' => ['uri' => 'composer.lock', 'uriBaseId' => '%SRCROOT%']],
                'logicalLocations' => [['name' => 'acme/http@1.2.0', 'kind' => 'package']],
            ]],
            'partialFingerprints' => ['kcodeFinding/v1' => $advisory->fingerprint()],
            'properties' => ['category' => 'sca', 'severity' => 'unknown', 'confidence' => 'medium', 'cwe' => 'CWE-79', 'cve' => 'CVE-2024-12345', 'cvssTenths' => 75, 'cvssVector' => 'CVSS:3.1/AV:N/AC:L'],
        ]], $document['runs'][1]['results']);

        $this->assertSame([['logicalLocations' => [['name' => 'acme/tool@3.0.0', 'kind' => 'package']]]], $document['runs'][2]['results'][0]['locations']);
        $this->assertSame('note', $document['runs'][2]['results'][0]['level']);

        $this->assertSame([
            'tool' => ['driver' => ['name' => 'gitleaks', 'version' => '8.30.1', 'rules' => []]],
            'invocations' => [[
                'executionSuccessful' => false,
                'toolExecutionNotifications' => [['level' => 'error', 'message' => ['text' => 'The gitleaks scan did not complete (timeout); it reports no result.']]],
            ]],
            'results' => [],
            'properties' => ['status' => 'timeout', 'providerSha256' => self::PIN, 'revision' => self::REVISION, 'sourceSha256' => self::SOURCE, 'dirty' => true, 'evidenceSha256' => self::DIGEST],
        ], $document['runs'][3]);
    }

    #[Test]
    public function rendersAScanWithoutReportsAsADocumentWithoutRuns(): void
    {
        $document = json_decode(SecurityReport::sarif($this->scan([]), []), true, 8, JSON_THROW_ON_ERROR);

        $this->assertSame(['$schema' => 'https://json.schemastore.org/sarif-2.1.0.json', 'version' => '2.1.0', 'runs' => []], $document);
    }

    private function policy(string $threshold): SecurityPolicy
    {
        return SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => $threshold]);
    }

    /**
     * @param list<ProviderScanReport> $reports
     * @param array{passed: bool, reasons: list<string>} $decision
     */
    private function scan(array $reports, array $decision = ['passed' => true, 'reasons' => []], bool $dirty = false): ScanResult
    {
        return new ScanResult($reports, $decision, new ScannedSource(self::REVISION, self::SOURCE, $dirty), self::DIGEST);
    }

    /** @param list<SecurityFinding> $findings */
    private function report(string $provider, string $version, ScanStatus $status = ScanStatus::Complete, array $findings = []): ProviderScanReport
    {
        return new ProviderScanReport(new ReportOrigin($provider, $version, self::PIN, self::SOURCE), $status, $findings);
    }

    private function source(string $provider, string $rule, string $file, int $line, string $severity, ?string $weakness, string $category = 'sast'): SecurityFinding
    {
        return SecurityFindingReader::read([
            'schema_version' => '1.0', 'provider' => $provider, 'provider_version' => '1.0', 'provider_sha256' => self::PIN, 'rule' => $rule,
            'category' => $category, 'subject_kind' => 'source', 'subject' => $file, 'line' => $line, 'occurrence' => $line . ':1-' . $line . ':9',
            'severity' => $severity, 'confidence' => 'medium', 'cwe' => $weakness, 'cve' => null, 'cvss_tenths' => null, 'cvss_vector' => null,
        ]);
    }

    private function package(string $provider, string $rule, string $package, string $severity, ?string $vulnerability, ?string $weakness = null, ?int $score = null, ?string $vector = null): SecurityFinding
    {
        return SecurityFindingReader::read([
            'schema_version' => '1.0', 'provider' => $provider, 'provider_version' => '1.0', 'provider_sha256' => self::PIN, 'rule' => $rule,
            'category' => 'sca', 'subject_kind' => 'package', 'subject' => $package, 'line' => null, 'occurrence' => 'advisory',
            'severity' => $severity, 'confidence' => 'medium', 'cwe' => $weakness, 'cve' => $vulnerability, 'cvss_tenths' => $score, 'cvss_vector' => $vector,
        ]);
    }
}
