<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Command\SecurityDependenciesCommand;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\EvidenceContext;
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
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use KaririCode\Devkit\Tests\Unit\Support\Versions;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * CLI contract of `security:dependencies` on the SBOM `kcode sbom` writes for the reference project
 * of tests/Fixtures/sbom, with evidence documents built by the evidence writer itself.
 */
#[CoversClass(SecurityDependenciesCommand::class)]
#[CoversClass(DocumentFile::class)]
final class SecurityDependenciesCommandTest extends KcodeTestCase
{
    private const string REVISION = 'f722a55d810db9c352963d6011c3e67eafb75021';
    private const string INVALID = 'Invalid arguments; see kcode security:dependencies --help.';
    private const string NO_SBOM = 'The SBOM was not admitted: it must be a CycloneDX 1.5 file written by kcode sbom of this DevKit release, of at most 16 MiB.';
    private const string NO_EVIDENCE = 'The evidence was not admitted: it must be the evidence JSON of kcode security:scan or security:sca, of at most 8 MiB.';
    private const string NO_TARGET = '--json must name a file in an existing directory, not a directory or a symbolic link.';

    private string $sbom;
    private string $out;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installReferenceProject();
        $this->sbom = $this->projectRoot . '/report.json';
        $this->out = \dirname($this->projectRoot) . '/out';
        mkdir($this->out, 0o700);
        $result = $this->kcode(['sbom', 'report.json'], environment: ['COMPOSER_ROOT_VERSION' => 'v2.0.0']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
    }

    #[Test]
    public function printsItsUsageWithoutAProject(): void
    {
        foreach (['--help', '-h'] as $flag) {
            $result = $this->kcode(['security:dependencies', $flag], \dirname($this->projectRoot));

            $this->assertSame(0, $result['exitCode']);
            $this->assertStringContainsString('Usage: kcode security:dependencies --sbom=<file> [--evidence=<file>] [--json=<file>]', $result['stdout']);
            $this->assertStringContainsString('it never treats', $result['stdout']);
            $this->assertStringContainsString('Exit codes: 0 the review was produced; 2 the input is invalid', $result['stdout']);
            $this->assertSame('', $result['stderr']);
        }
    }

    #[Test]
    public function isListedNextToTheOtherSecurityCommands(): void
    {
        $listing = (string) preg_replace('/\x1b\[[0-9;]*m/', '', $this->kcode(['--help'])['stdout']);

        foreach (['security', 'security:sca', 'security:scan', 'security:dependencies', 'secret:scan', 'sbom'] as $command) {
            $this->assertMatchesRegularExpression(\sprintf('/^  %s +[A-Z]/m', preg_quote($command, '/')), $listing);
        }
    }

    #[Test]
    public function reviewsTheLicensesOfEveryScopeAndSaysThatNoFindingIsKnownWithoutEvidence(): void
    {
        $result = $this->review();
        $digest = hash_file('sha256', $this->sbom);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertSame(<<<TEXT
            Dependency and license review of fixture/shop 2.0.0
            Inventory: 10 package(s), toolchain inventoried; SBOM SHA-256 {$digest}.
            Findings: no evidence was given, so no finding is known. That is not a clean result.

              SCOPE        PACKAGES SPDX LICENSE OTHER LICENSE NO LICENSE WITH FINDINGS  DEPENDENCY AUDIT
              runtime             6            4             1          1             -  not assessed
              development         2            2             0          0             -  not assessed
              toolchain           3            3             0          0             -  not assessed

            Declared SPDX licenses: MIT 6, Apache-2.0 1, BSD-3-Clause 1, GPL-3.0-or-later 1

            License not identified: 2 package(s)
              runtime                  fixture/branch dev-feature/login: no license declared
              runtime                  fixture/closed 3.0.0: declares "proprietary", not an SPDX identifier

            Unresolved requirements: 1
              fixture/logger 1.0.0 requires fixture/missing, which no locked package satisfies

            This review repeats declared metadata. It is not a statement of license compliance: 2 package(s) have no identified license.

            TEXT, $result['stdout']);
    }

    #[Test]
    public function attributesAuditFindingsToThePackagesOfEachScopeAndRecordsTheReview(): void
    {
        $evidence = $this->evidence([
            'composer-audit' => [
                $this->finding('composer-audit', 'fixture/uri', 'PKSA-aaaa-bbbb-cccc', 'high', 'CVE-2024-0001'),
                $this->finding('composer-audit', 'fixture/assert', 'composer-abandoned', 'unknown'),
                // The lock spells this package "Fixture/Legacy"; Composer reports names in lowercase.
                $this->finding('composer-audit', 'fixture/legacy', 'PKSA-dddd-eeee-ffff', 'medium'),
            ],
            'composer-audit-toolchain' => [
                $this->finding('composer-audit-toolchain', 'fixture/assert', 'composer-abandoned', 'unknown'),
                $this->finding('composer-audit-toolchain', 'fixture/uri', 'PKSA-gggg-hhhh-iiii', 'low'),
            ],
        ]);
        $sbomDigest = hash_file('sha256', $this->sbom);
        $evidenceDigest = hash_file('sha256', $evidence);
        $revision = self::REVISION;

        $result = $this->review(['evidence' => $evidence, 'json' => $this->out . '/review.json']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertSame(<<<TEXT
            Dependency and license review of fixture/shop 2.0.0
            Inventory: 10 package(s), toolchain inventoried; SBOM SHA-256 {$sbomDigest}.
            Findings: evidence of revision {$revision} (clean), SHA-256 {$evidenceDigest}.

              SCOPE        PACKAGES SPDX LICENSE OTHER LICENSE NO LICENSE WITH FINDINGS  DEPENDENCY AUDIT
              runtime             6            4             1          1             2  complete
              development         2            2             0          0             1  complete
              toolchain           3            3             0          0             2  complete

            Declared SPDX licenses: MIT 6, Apache-2.0 1, BSD-3-Clause 1, GPL-3.0-or-later 1

            License not identified: 2 package(s)
              runtime                  fixture/branch dev-feature/login: no license declared
              runtime                  fixture/closed 3.0.0: declares "proprietary", not an SPDX identifier

            Packages with findings: 4
              runtime                  Fixture/Legacy 1.0.0: PKSA-dddd-eeee-ffff (medium)
              development+toolchain    fixture/assert 1.0.1: composer-abandoned (unknown)
              runtime                  fixture/uri 1.4.2: PKSA-aaaa-bbbb-cccc (high, CVE-2024-0001)
              toolchain                fixture/uri 2.0.0: PKSA-gggg-hhhh-iiii (low)

            Unresolved requirements: 1
              fixture/logger 1.0.0 requires fixture/missing, which no locked package satisfies

            This review repeats declared metadata. It is not a statement of license compliance: 2 package(s) have no identified license.

            TEXT, $result['stdout']);

        $this->assertSame(['evidence.json', 'review.json'], $this->entries($this->out));
        $bytes = (string) file_get_contents($this->out . '/review.json');
        $this->assertStringEndsWith("}\n", $bytes);
        $document = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);
        $this->assertSame(['schema_version', 'subject', 'sbom_sha256', 'toolchain', 'evidence', 'scopes', 'packages', 'unresolved', 'unmatched_findings'], array_keys($document));
        $this->assertSame(
            [
                'schema_version' => '1.0',
                'subject' => ['name' => 'fixture/shop', 'version' => '2.0.0'],
                'sbom_sha256' => $sbomDigest,
                'toolchain' => 'inventoried',
                'evidence' => ['sha256' => $evidenceDigest, 'revision' => self::REVISION, 'dirty' => false],
                'scopes' => [
                    'runtime' => ['packages' => 6, 'license_identified' => 4, 'license_unidentified' => 1, 'license_missing' => 1, 'packages_with_findings' => 2, 'audit' => 'complete'],
                    'development' => ['packages' => 2, 'license_identified' => 2, 'license_unidentified' => 0, 'license_missing' => 0, 'packages_with_findings' => 1, 'audit' => 'complete'],
                    'toolchain' => ['packages' => 3, 'license_identified' => 3, 'license_unidentified' => 0, 'license_missing' => 0, 'packages_with_findings' => 2, 'audit' => 'complete'],
                ],
                'unresolved' => [['package' => 'fixture/logger', 'version' => '1.0.0', 'requirement' => 'fixture/missing']],
                'unmatched_findings' => 0,
            ],
            array_diff_key($document, ['packages' => true]),
        );
        $packages = $document['packages'];
        $this->assertIsArray($packages);
        $abandoned = static fn(string $provider): array => ['provider' => $provider, 'rule' => 'composer-abandoned', 'cve' => null, 'severity' => 'unknown'];
        $this->assertSame(
            [
                ['Fixture/Legacy', '1.0.0', ['runtime'], 'identified', ['MIT'], [], [['provider' => 'composer-audit', 'rule' => 'PKSA-dddd-eeee-ffff', 'cve' => null, 'severity' => 'medium']], []],
                ['fixture/analyser', '1.0.0', ['toolchain'], 'identified', ['MIT'], [], [], []],
                ['fixture/assert', '1.0.1', ['development', 'toolchain'], 'identified', ['GPL-3.0-or-later'], [], [$abandoned('composer-audit'), $abandoned('composer-audit-toolchain')], []],
                ['fixture/branch', 'dev-feature/login', ['runtime'], 'missing', [], [], [], []],
                ['fixture/closed', '3.0.0', ['runtime'], 'unidentified', [], ['proprietary'], [], []],
                ['fixture/http', '2.1.0', ['runtime'], 'identified', ['MIT'], [], [], []],
                ['fixture/logger', '1.0.0', ['runtime'], 'identified', ['BSD-3-Clause'], [], [], ['fixture/missing']],
                ['fixture/test-kit', '1.2.0', ['development'], 'identified', ['MIT'], [], [], []],
                ['fixture/uri', '1.4.2', ['runtime'], 'identified', ['MIT', 'Apache-2.0'], [], [['provider' => 'composer-audit', 'rule' => 'PKSA-aaaa-bbbb-cccc', 'cve' => 'CVE-2024-0001', 'severity' => 'high']], []],
                ['fixture/uri', '2.0.0', ['toolchain'], 'identified', ['MIT'], [], [['provider' => 'composer-audit-toolchain', 'rule' => 'PKSA-gggg-hhhh-iiii', 'cve' => null, 'severity' => 'low']], []],
            ],
            array_map(static function (mixed $package): array {
                self::assertIsArray($package);
                self::assertSame(['name', 'version', 'scopes', 'license', 'licenses', 'unidentified', 'findings', 'unresolved'], array_keys($package));

                return array_values($package);
            }, $packages),
        );
    }

    #[Test]
    public function saysWhichAuditDidNotCompleteInsteadOfCountingItsPackagesAsClean(): void
    {
        $evidence = $this->evidence(
            ['composer-audit' => [], 'composer-audit-toolchain' => [$this->finding('composer-audit-toolchain', 'fixture/uri', 'PKSA-gggg-hhhh-iiii', 'low')]],
            ['composer-audit-toolchain' => ScanStatus::Timeout],
            dirty: true,
        );

        $result = $this->review(['evidence' => $evidence]);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString(\sprintf("Findings: evidence of revision %s (with uncommitted changes), SHA-256 %s.\n", self::REVISION, hash_file('sha256', $evidence)), $result['stdout']);
        $this->assertStringContainsString("  runtime             6            4             1          1             0  complete\n", $result['stdout']);
        $this->assertStringContainsString("  development         2            2             0          0             0  complete\n", $result['stdout']);
        $this->assertStringContainsString("  toolchain           3            3             0          0             -  timeout\n", $result['stdout']);
        $this->assertStringNotContainsString('Packages with findings', $result['stdout']);
    }

    #[Test]
    public function failsWhenTheEvidenceHoldsFindingsForPackagesTheSbomDoesNotList(): void
    {
        $evidence = $this->evidence([
            'composer-audit' => [
                $this->finding('composer-audit', 'fixture/uri', 'PKSA-aaaa-bbbb-cccc', 'high'),
                $this->finding('composer-audit', 'other/package', 'PKSA-dddd-eeee-ffff', 'high'),
                // A tool only: the project lock, which this audit covers, does not hold it.
                $this->finding('composer-audit', 'fixture/analyser', 'PKSA-gggg-hhhh-iiii', 'low'),
            ],
        ]);

        $result = $this->review(['evidence' => $evidence, 'json' => $this->out . '/review.json']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $result['stderr']);
        $this->assertStringContainsString("Packages with findings: 1\n  runtime                  fixture/uri 1.4.2: PKSA-aaaa-bbbb-cccc (high)\n", $result['stdout']);
        $this->assertStringContainsString(
            "\nThe evidence holds findings for 2 package(s) the SBOM does not list in that scope: the two do not describe the same locks.\n",
            $result['stdout'],
        );
        $document = json_decode((string) file_get_contents($this->out . '/review.json'), true, 16, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);
        $this->assertSame(2, $document['unmatched_findings']);
    }

    #[Test]
    public function readsAnSbomAndEvidenceFromOutsideAProject(): void
    {
        $directory = \dirname($this->projectRoot);
        rename($this->sbom, $this->out . '/sbom.cdx.json');
        $evidence = $this->evidence(['composer-audit' => []]);

        $result = $this->kcode(['security:dependencies', '--evidence=' . $evidence, '--json=out/review.json', '--sbom=out/sbom.cdx.json'], $directory);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertStringStartsWith("Dependency and license review of fixture/shop 2.0.0\n", $result['stdout']);
        $this->assertSame(['evidence.json', 'review.json', 'sbom.cdx.json'], $this->entries($this->out));
    }

    #[Test]
    public function doesNotPrintDeclaredTextThatIsNotPlain(): void
    {
        $document = json_decode((string) file_get_contents($this->sbom), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);
        $this->assertIsArray($document['components']);
        $this->assertIsArray($document['components'][4]);
        $document['components'][4]['licenses'] = [['license' => ['name' => "see \x1b[31mLICENSE\x1b[0m\nResult: passed."]]];
        file_put_contents($this->sbom, json_encode($document, JSON_THROW_ON_ERROR));

        $result = $this->review();

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString("  runtime                  fixture/closed 3.0.0: declares \"(license text not shown)\", not an SPDX identifier\n", $result['stdout']);
        $this->assertStringNotContainsString("\x1b", $result['stdout']);
        $this->assertStringNotContainsString('Result: passed', $result['stdout']);
    }

    /** @param list<string> $arguments */
    #[Test]
    #[DataProvider('invalidArguments')]
    public function refusesArgumentsThatAreNotItsOptionsOnceEach(array $arguments): void
    {
        $result = $this->kcode(['security:dependencies', ...$arguments]);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString(self::INVALID, $result['stderr']);
        $this->assertSame([], $this->entries($this->out));
    }

    /** @return iterable<string, array{list<string>}> */
    public static function invalidArguments(): iterable
    {
        yield 'no argument' => [[]];
        yield 'no SBOM' => [['--json=review.json']];
        yield 'unknown option' => [['--sbom=report.json', '--sarif=review.sarif']];
        yield 'repeated option' => [['--sbom=report.json', '--sbom=report.json']];
        yield 'positional argument' => [['--sbom=report.json', 'review.json']];
        yield 'option without a value' => [['--sbom']];
        yield 'empty value' => [['--sbom=']];
        yield 'uppercase option' => [['--SBOM=report.json']];
        yield 'value over the limit' => [['--sbom=' . str_repeat('a', 4096)]];
    }

    #[Test]
    #[DataProvider('foreignSboms')]
    public function doesNotAdmitAnSbomItDidNotWrite(string $case): void
    {
        $document = json_decode((string) file_get_contents($this->sbom), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);
        $this->assertIsArray($document['metadata']);
        $path = $this->sbom;
        match ($case) {
            'missing file' => $path = $this->projectRoot . '/absent.json',
            'directory' => $path = $this->projectRoot . '/src',
            'not JSON' => file_put_contents($path, 'canary-not-json'),
            'another specification version' => file_put_contents($path, json_encode(['specVersion' => '1.4'] + $document, JSON_THROW_ON_ERROR)),
            // What a generator without the scope labels writes, such as kcode sbom before this release.
            'no scope labels' => file_put_contents($path, json_encode(['components' => [['group' => 'vendor', 'name' => 'canary-library', 'version' => '1.0.0']]] + $document, JSON_THROW_ON_ERROR)),
            'no toolchain statement' => file_put_contents($path, json_encode(['metadata' => array_diff_key($document['metadata'], ['properties' => true])] + $document, JSON_THROW_ON_ERROR)),
            'over the size limit' => $this->sparse($path, 16_777_217),
            default => $this->fail('Unknown case.'),
        };

        $result = $this->review(['sbom' => $path, 'json' => $this->out . '/review.json']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString(self::NO_SBOM, $result['stderr']);
        $this->assertStringNotContainsString('canary', $result['stderr']);
        $this->assertStringNotContainsString('Warning', $result['stderr']);
        $this->assertSame([], $this->entries($this->out));
    }

    /** @return iterable<string, array{string}> */
    public static function foreignSboms(): iterable
    {
        foreach (['missing file', 'directory', 'not JSON', 'another specification version', 'no scope labels', 'no toolchain statement', 'over the size limit'] as $case) {
            yield $case => [$case];
        }
    }

    #[Test]
    #[DataProvider('foreignEvidence')]
    public function doesNotAdmitEvidenceItCannotRead(string $case): void
    {
        $path = $this->out . '/evidence.json';
        match ($case) {
            'missing file' => null,
            'directory' => $path = $this->out,
            'not JSON' => file_put_contents($path, 'canary-not-json'),
            'an SBOM' => copy($this->sbom, $path),
            'a document without reports' => file_put_contents($path, json_encode(array_diff_key($this->decoded($this->evidence(['composer-audit' => []])), ['reports' => true]), JSON_THROW_ON_ERROR)),
            'over the size limit' => $this->sparse($path, 8_388_609),
            default => $this->fail('Unknown case.'),
        };
        $before = $this->entries($this->out);

        $result = $this->review(['evidence' => $path, 'json' => $this->out . '/review.json']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString(self::NO_EVIDENCE, $result['stderr']);
        $this->assertStringNotContainsString('canary', $result['stderr']);
        $this->assertStringNotContainsString('Warning', $result['stderr']);
        $this->assertSame($before, $this->entries($this->out));
    }

    /** @return iterable<string, array{string}> */
    public static function foreignEvidence(): iterable
    {
        foreach (['missing file', 'directory', 'not JSON', 'an SBOM', 'a document without reports', 'over the size limit'] as $case) {
            yield $case => [$case];
        }
    }

    #[Test]
    public function refusesAReportFileItCannotReplaceBeforeItReadsAnything(): void
    {
        symlink($this->out . '/target.json', $this->out . '/link.json');
        foreach ([$this->out, $this->out . '/link.json', $this->out . '/missing/review.json'] as $target) {
            // The SBOM is not admissible either; the report target is what the command names.
            $result = $this->review(['sbom' => $this->projectRoot . '/absent.json', 'json' => $target]);

            $this->assertSame(2, $result['exitCode']);
            $this->assertSame('', $result['stdout']);
            $this->assertStringContainsString(self::NO_TARGET, $result['stderr']);
            $this->assertStringNotContainsString('The SBOM was not admitted', $result['stderr']);
        }
        $this->assertSame(['link.json'], $this->entries($this->out));
    }

    #[Test]
    public function saysSoWhenTheReportFileCannotBeWritten(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('A read-only directory does not stop the superuser.');
        }
        chmod($this->out, 0o500);
        $result = $this->review(['json' => $this->out . '/review.json']);
        chmod($this->out, 0o700);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringStartsWith("Dependency and license review of fixture/shop 2.0.0\n", $result['stdout']);
        $this->assertStringContainsString('The report file could not be written; the review above is not recorded.', $result['stderr']);
        $this->assertStringNotContainsString('Warning', $result['stdout'] . $result['stderr']);
        $this->assertSame([], $this->entries($this->out));
    }

    #[Test]
    public function replacesAnEarlierReportInOneStep(): void
    {
        file_put_contents($this->out . '/review.json', 'an earlier report');

        $result = $this->review(['json' => $this->out . '/review.json']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame(['review.json'], $this->entries($this->out));
        $this->assertSame('fixture/shop', $this->decoded($this->out . '/review.json')['subject']['name'] ?? null);
    }

    /**
     * @param array{sbom?: string, evidence?: string, json?: string} $options
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function review(array $options = []): array
    {
        $arguments = [];
        foreach ($options + ['sbom' => $this->sbom] as $name => $value) {
            $arguments[] = \sprintf('--%s=%s', $name, $value);
        }

        return $this->kcode(['security:dependencies', ...$arguments]);
    }

    /**
     * Writes an evidence document of the dependency audits and returns its path.
     * @param array<string, list<SecurityFinding>> $findings Findings by provider
     * @param array<string, ScanStatus> $statuses Status of a provider that did not complete
     */
    private function evidence(array $findings, array $statuses = [], bool $dirty = false): string
    {
        $entries = array_map(
            static fn(string $id): array => ['id' => $id, 'version' => '2.11.3', 'sha256' => str_repeat('a', 64), 'path' => '/opt/' . $id, 'timeout_ms' => 1000, 'output_bytes' => 1024],
            array_keys($findings),
        );
        $configuration = SecurityConfiguration::fromJson(json_encode(['schema_version' => '1.0', 'required' => array_keys($findings), 'providers' => $entries], JSON_THROW_ON_ERROR));
        $policy = SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => 'high']);
        $context = new EvidenceContext($configuration, $policy, new ScannedSource(GitRevision::from(self::REVISION), Sha256::from(str_repeat('b', 64)), $dirty), RunId::random());
        $scope = SecurityEvidence::scope($context);
        $reports = [];
        foreach ($findings as $id => $list) {
            $reports[] = new ProviderScanReport(new ReportOrigin($id, Versions::of('2.11.3'), Sha256::from(str_repeat('a', 64)), $scope), $statuses[$id] ?? ScanStatus::Complete, $list);
        }
        file_put_contents($this->out . '/evidence.json', SecurityEvidence::create($context, $reports));

        return $this->out . '/evidence.json';
    }

    private function finding(string $provider, string $package, string $rule, string $severity, ?string $cve = null): SecurityFinding
    {
        return SecurityFindingReader::read([
            'schema_version' => '1.0', 'provider' => $provider, 'provider_version' => '2.11.3', 'provider_sha256' => str_repeat('a', 64),
            'category' => 'sca', 'subject_kind' => 'package', 'subject' => $package, 'line' => null, 'rule' => $rule, 'occurrence' => $rule,
            'severity' => $severity, 'confidence' => 'unknown', 'cve' => $cve, 'cwe' => null, 'cvss_tenths' => null, 'cvss_vector' => null,
        ]);
    }

    /** @return array<array-key, mixed> */
    private function decoded(string $path): array
    {
        $document = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);

        return $document;
    }

    /** A file of the given size that takes no space: the limit is on what is read, not on what is stored. */
    private function sparse(string $path, int $bytes): void
    {
        $handle = fopen($path, 'w');
        $this->assertIsResource($handle);
        ftruncate($handle, $bytes);
        fclose($handle);
    }

    /** @return list<string> */
    private function entries(string $directory): array
    {
        $entries = array_values(array_diff((array) scandir($directory), ['.', '..']));
        sort($entries);

        return array_map(strval(...), $entries);
    }
}
