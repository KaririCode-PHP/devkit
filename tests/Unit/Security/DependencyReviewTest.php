<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Security\AuditState;
use KaririCode\Devkit\Security\DeclaredLicenses;
use KaririCode\Devkit\Security\DependencyInventory;
use KaririCode\Devkit\Security\DependencyReview;
use KaririCode\Devkit\Security\DependencyReviewRecord;
use KaririCode\Devkit\Security\DependencyScope;
use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\InventoriedPackage;
use KaririCode\Devkit\Security\LicenseState;
use KaririCode\Devkit\Security\PackageFinding;
use KaririCode\Devkit\Security\PackageVersion;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ReportOrigin;
use KaririCode\Devkit\Security\ReviewedEvidence;
use KaririCode\Devkit\Security\ReviewedPackage;
use KaririCode\Devkit\Security\RunId;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\ScopeSummary;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingReader;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\Security\SecurityPolicyReader;
use KaririCode\Devkit\Security\ToolchainInventory;
use KaririCode\Devkit\Security\UnresolvedRequirement;
use KaririCode\Devkit\Tests\Unit\Support\Versions;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DependencyReview::class)]
#[CoversClass(DependencyReviewRecord::class)]
#[CoversClass(DeclaredLicenses::class)]
#[CoversClass(DependencyScope::class)]
#[CoversClass(InventoriedPackage::class)]
#[CoversClass(LicenseState::class)]
#[CoversClass(PackageFinding::class)]
#[CoversClass(PackageVersion::class)]
#[CoversClass(ReviewedEvidence::class)]
#[CoversClass(ReviewedPackage::class)]
#[CoversClass(ScopeSummary::class)]
#[CoversClass(ToolchainInventory::class)]
#[CoversClass(UnresolvedRequirement::class)]
final class DependencyReviewTest extends TestCase
{
    private const string REVISION = 'f722a55d810db9c352963d6011c3e67eafb75021';
    private const string SBOM = '246eee638b7e0edb0a1b3f8676b6c5d7599da215bdb1dde77a1f6b9289a48ecc';

    #[Test]
    public function attributesEachFindingToThePackageOfTheLockItWasFoundIn(): void
    {
        $evidence = self::evidence([
            'composer-audit' => [
                $this->finding('composer-audit', 'vendor/uri', 'PKSA-aaaa-bbbb-cccc', 'high', 'CVE-2024-0001'),
                $this->finding('composer-audit', 'Vendor/Assert', 'composer-abandoned', 'unknown'),
            ],
            'composer-audit-toolchain' => [
                $this->finding('composer-audit-toolchain', 'vendor/uri', 'PKSA-dddd-eeee-ffff', 'low'),
                $this->finding('composer-audit-toolchain', 'vendor/assert', 'composer-abandoned', 'unknown'),
                $this->finding('composer-audit-toolchain', 'vendor/tool', 'PKSA-gggg-hhhh-iiii', 'critical', 'CVE-2025-12345'),
            ],
        ]);

        $review = DependencyReview::create($this->inventory(), Sha256::from(self::SBOM), $evidence);

        $this->assertSame(0, $review->unmatched);
        $this->assertSame(
            [
                'vendor/assert 1.0.1' => ['composer-audit: composer-abandoned', 'composer-audit-toolchain: composer-abandoned'],
                'vendor/closed 3.0.0' => [],
                'vendor/http 2.1.0' => [],
                'vendor/tool 3.0.0' => ['composer-audit-toolchain: PKSA-gggg-hhhh-iiii'],
                // One name, two locks, two versions: each audit speaks for the version of its own lock.
                'vendor/uri 1.4.2' => ['composer-audit: PKSA-aaaa-bbbb-cccc'],
                'vendor/uri 2.0.0' => ['composer-audit-toolchain: PKSA-dddd-eeee-ffff'],
            ],
            array_column(array_map(static fn(ReviewedPackage $reviewed): array => [
                $reviewed->package->identity->name . ' ' . $reviewed->package->identity->version,
                array_map(static fn(PackageFinding $finding): string => $finding->audit . ': ' . $finding->rule, $reviewed->findings),
            ], $review->packages), 1, 0),
        );
        $this->assertSame(
            [
                'runtime' => ['packages' => 3, 'license_identified' => 2, 'license_unidentified' => 1, 'license_missing' => 0, 'packages_with_findings' => 1, 'audit' => 'complete'],
                'development' => ['packages' => 1, 'license_identified' => 0, 'license_unidentified' => 0, 'license_missing' => 1, 'packages_with_findings' => 1, 'audit' => 'complete'],
                'toolchain' => ['packages' => 3, 'license_identified' => 2, 'license_unidentified' => 0, 'license_missing' => 1, 'packages_with_findings' => 3, 'audit' => 'complete'],
            ],
            DependencyReviewRecord::scopes($review->scopes),
        );
        $this->assertEquals(new ReviewedEvidence(Sha256::of($evidence), GitRevision::from(self::REVISION), false), $review->evidence);
    }

    #[Test]
    public function summarizesScopesLicensesFindingsAndUnresolvedRequirements(): void
    {
        $evidence = self::evidence([
            'composer-audit' => [
                $this->finding('composer-audit', 'vendor/uri', 'PKSA-aaaa-bbbb-cccc', 'high', 'CVE-2024-0001'),
                $this->finding('composer-audit', 'vendor/assert', 'composer-abandoned', 'unknown'),
            ],
            'composer-audit-toolchain' => [$this->finding('composer-audit-toolchain', 'vendor/assert', 'composer-abandoned', 'unknown')],
        ], dirty: true);
        $digest = hash('sha256', $evidence);
        $revision = self::REVISION;
        $sbom = self::SBOM;

        $this->assertSame(<<<TEXT
            Dependency and license review of acme/shop 1.0.0
            Inventory: 6 package(s), toolchain inventoried; SBOM SHA-256 {$sbom}.
            Findings: evidence of revision {$revision} (with uncommitted changes), SHA-256 {$digest}.

              SCOPE        PACKAGES SPDX LICENSE OTHER LICENSE NO LICENSE WITH FINDINGS  DEPENDENCY AUDIT
              runtime             3            2             1          0             1  complete
              development         1            0             0          1             1  complete
              toolchain           3            2             0          1             1  complete

            Declared SPDX licenses: MIT 4, Apache-2.0 1

            License not identified: 2 package(s)
              development+toolchain    vendor/assert 1.0.1: no license declared
              runtime                  vendor/closed 3.0.0: declares "proprietary", "Custom (see LICENSE)", not an SPDX identifier

            Packages with findings: 2
              development+toolchain    vendor/assert 1.0.1: composer-abandoned (unknown)
              runtime                  vendor/uri 1.4.2: PKSA-aaaa-bbbb-cccc (high, CVE-2024-0001)

            Unresolved requirements: 2
              acme/shop 1.0.0 requires vendor/absent, which no locked package satisfies
              vendor/http 2.1.0 requires vendor/missing, which no locked package satisfies

            This review repeats declared metadata. It is not a statement of license compliance: 2 package(s) have no identified license.

            TEXT, DependencyReview::create($this->inventory(), Sha256::from(self::SBOM), $evidence)->summary());
    }

    #[Test]
    public function saysThatNoFindingIsKnownWithoutEvidence(): void
    {
        $review = DependencyReview::create($this->inventory(), Sha256::from(self::SBOM), null);

        $this->assertNull($review->evidence);
        foreach ($review->scopes as $scope) {
            $this->assertNull($scope->withFindings);
            $this->assertNull($scope->audit);
            $this->assertSame(AuditState::NotAssessed, $scope->auditState());
        }
        $summary = $review->summary();
        $this->assertStringContainsString("Findings: no evidence was given, so no finding is known. That is not a clean result.\n", $summary);
        $this->assertStringContainsString("  runtime             3            2             1          0             -  not assessed\n", $summary);
        $this->assertStringNotContainsString('Packages with findings', $summary);
    }

    #[Test]
    public function reportsOneAuditThatIsMissingAndOneThatDidNotComplete(): void
    {
        // The toolchain audit failed; whatever its report holds is not a result.
        $evidence = self::evidence(
            ['composer-audit-toolchain' => [$this->finding('composer-audit-toolchain', 'vendor/tool', 'PKSA-gggg-hhhh-iiii', 'critical')]],
            ['composer-audit-toolchain' => ScanStatus::Error],
        );

        $review = DependencyReview::create($this->inventory(), Sha256::from(self::SBOM), $evidence);

        $this->assertSame(0, $review->unmatched);
        $this->assertSame(['not_assessed', 'not_assessed', 'error'], self::audits($review));
        $this->assertSame([null, null, null], array_map(static fn(ScopeSummary $scope): ?int => $scope->withFindings, $review->scopes));
        $this->assertSame([], array_merge(...array_column($review->packages, 'findings')));
        $this->assertStringContainsString("  toolchain           3            2             0          1             -  error\n", $review->summary());
    }

    #[Test]
    public function countsFindingsForPackagesTheInventoryDoesNotListInThatScope(): void
    {
        $review = DependencyReview::create($this->inventory(), Sha256::from(self::SBOM), self::evidence([
            'composer-audit' => [
                $this->finding('composer-audit', 'vendor/unknown', 'PKSA-aaaa-bbbb-cccc', 'high'),
                $this->finding('composer-audit', 'vendor/unknown', 'PKSA-dddd-eeee-ffff', 'low'),
                // In the inventory, but only as a tool: the project lock does not hold it.
                $this->finding('composer-audit', 'vendor/tool', 'PKSA-gggg-hhhh-iiii', 'low'),
            ],
            'composer-audit-toolchain' => [$this->finding('composer-audit-toolchain', 'vendor/http', 'PKSA-gggg-hhhh-iiii', 'low')],
        ]));

        $this->assertSame(3, $review->unmatched);
        $this->assertSame(3, DependencyReviewRecord::fields($review)['unmatched_findings']);
        $this->assertStringContainsString(
            "\nThe evidence holds findings for 3 package(s) the SBOM does not list in that scope: the two do not describe the same locks.\n",
            $review->summary(),
        );
    }

    #[Test]
    public function leavesTheFindingsOfOtherProvidersOut(): void
    {
        $source = SecurityFindingReader::read(array_replace(SecurityFindingRecord::fields($this->finding('semgrep', 'vendor/http', 'kcode.php.eval', 'high')), [
            'category' => 'sast', 'subject_kind' => 'source', 'subject' => 'src/Http.php', 'line' => 7,
        ]));

        $review = DependencyReview::create($this->inventory(), Sha256::from(self::SBOM), self::evidence([
            'composer-audit' => [],
            'semgrep' => [$source, $this->finding('semgrep', 'vendor/http', 'kcode.php.package', 'high')],
        ]));

        $this->assertSame(0, $review->unmatched);
        $this->assertSame([], array_merge(...array_column($review->packages, 'findings')));
        $this->assertSame(['complete', 'complete', 'not_assessed'], self::audits($review));
    }

    #[Test]
    public function exportsTheReviewAsOneDocument(): void
    {
        $evidence = self::evidence(['composer-audit' => [$this->finding('composer-audit', 'vendor/uri', 'PKSA-aaaa-bbbb-cccc', 'high', 'CVE-2024-0001')]]);

        $document = DependencyReviewRecord::fields(DependencyReview::create($this->inventory(), Sha256::from(self::SBOM), $evidence));

        $this->assertSame(['schema_version', 'subject', 'sbom_sha256', 'toolchain', 'evidence', 'scopes', 'packages', 'unresolved', 'unmatched_findings'], array_keys($document));
        $this->assertSame('1.0', $document['schema_version']);
        $this->assertSame(['name' => 'acme/shop', 'version' => '1.0.0'], $document['subject']);
        $this->assertSame(self::SBOM, $document['sbom_sha256']);
        $this->assertSame('inventoried', $document['toolchain']);
        $this->assertIsArray($document['packages']);
        $this->assertSame(
            [
                'name' => 'vendor/uri', 'version' => '1.4.2', 'scopes' => ['runtime'], 'license' => 'identified',
                'licenses' => ['MIT', 'Apache-2.0'], 'unidentified' => [],
                'findings' => [['provider' => 'composer-audit', 'rule' => 'PKSA-aaaa-bbbb-cccc', 'cve' => 'CVE-2024-0001', 'severity' => 'high']],
                'unresolved' => [],
            ],
            $document['packages'][4],
        );
        $this->assertSame(
            [
                ['package' => 'acme/shop', 'version' => '1.0.0', 'requirement' => 'vendor/absent'],
                ['package' => 'vendor/http', 'version' => '2.1.0', 'requirement' => 'vendor/missing'],
            ],
            $document['unresolved'],
        );
    }

    #[Test]
    public function listsAHundredPackagesPerSectionAndCountsTheRest(): void
    {
        $components = array_map(
            static fn(int $index): array => self::component('vendor/p' . str_pad((string) $index, 3, '0', STR_PAD_LEFT), '1.0.0', ['runtime'], []),
            range(1, 130),
        );

        $summary = DependencyReview::create($this->inventory($components), Sha256::from(self::SBOM), null)->summary();

        $this->assertStringContainsString("License not identified: 130 package(s)\n", $summary);
        $this->assertStringContainsString("vendor/p100 1.0.0: no license declared\n  ... and 30 more; the JSON report lists all of them.\n", $summary);
        $this->assertStringNotContainsString('vendor/p101', $summary);
        $this->assertStringContainsString("Declared SPDX licenses: none\n", $summary);
        $this->assertStringEndsWith("It is not a statement of license compliance: 130 package(s) have no identified license.\n", $summary);
    }

    #[Test]
    public function doesNotAddACaveatCountWhenEveryLicenseIsIdentified(): void
    {
        $summary = DependencyReview::create($this->inventory([self::component('vendor/library', '1.0.0', ['runtime'], ['MIT'])], []), Sha256::from(self::SBOM), null)->summary();

        $this->assertStringEndsWith("\nThis review repeats declared metadata. It is not a statement of license compliance.\n", $summary);
        $this->assertStringNotContainsString('License not identified', $summary);
        $this->assertStringNotContainsString('Unresolved requirements', $summary);
    }

    #[Test]
    public function matchesAPackageInBothScopesOfTheProjectLockWithItsAuditOnce(): void
    {
        $evidence = self::evidence(['composer-audit' => [
            $this->finding('composer-audit', 'vendor/uri', 'PKSA-aaaa-bbbb-cccc', 'high'),
            $this->finding('composer-audit', 'Vendor/URI', 'PKSA-dddd-eeee-ffff', 'low', 'CVE-2024-0002'),
        ]]);
        $digest = hash('sha256', $evidence);
        $revision = self::REVISION;
        $sbom = self::SBOM;

        // Both scopes of the package come from the project lock, which is audited once for its name.
        $review = DependencyReview::create($this->inventory([
            self::component('vendor/http', '1.0.0', ['development'], ['Apache-2.0', 'MIT']),
            self::component('vendor/uri', '2.0.0', ['runtime', 'development'], ['MIT', 'MIT'], ['Custom'], ['zeta/x']),
        ], []), Sha256::from(self::SBOM), $evidence);

        $this->assertSame(0, $review->unmatched);
        $this->assertSame(
            [[], ['PKSA-dddd-eeee-ffff', 'PKSA-aaaa-bbbb-cccc']],
            array_map(static fn(ReviewedPackage $reviewed): array => array_column($reviewed->findings, 'rule'), $review->packages),
        );
        $this->assertSame(<<<TEXT
            Dependency and license review of acme/shop 1.0.0
            Inventory: 2 package(s), toolchain inventoried; SBOM SHA-256 {$sbom}.
            Findings: evidence of revision {$revision} (clean), SHA-256 {$digest}.

              SCOPE        PACKAGES SPDX LICENSE OTHER LICENSE NO LICENSE WITH FINDINGS  DEPENDENCY AUDIT
              runtime             1            0             1          0             1  complete
              development         2            1             1          0             1  complete
              toolchain           0            0             0          0             -  not assessed

            Declared SPDX licenses: MIT 2, Apache-2.0 1

            License not identified: 1 package(s)
              runtime+development      vendor/uri 2.0.0: declares "Custom", not an SPDX identifier

            Packages with findings: 1
              runtime+development      vendor/uri 2.0.0: PKSA-dddd-eeee-ffff (low, CVE-2024-0002); PKSA-aaaa-bbbb-cccc (high)

            Unresolved requirements: 1
              vendor/uri 2.0.0 requires zeta/x, which no locked package satisfies

            This review repeats declared metadata. It is not a statement of license compliance: 1 package(s) have no identified license.

            TEXT, $review->summary());
    }

    #[Test]
    #[DataProvider('unreadableEvidence')]
    public function refusesEvidenceItCannotRead(string $evidence, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        DependencyReview::create($this->inventory(), Sha256::from(self::SBOM), $evidence);
    }

    /** @return iterable<string, array{string, string}> */
    public static function unreadableEvidence(): iterable
    {
        $valid = json_decode(self::evidence(['composer-audit' => []]), true, 16, JSON_THROW_ON_ERROR);
        \assert(\is_array($valid));

        yield 'not JSON' => ['{', 'Invalid evidence context.'];
        yield 'no context' => [json_encode(array_diff_key($valid, ['context' => true]), JSON_THROW_ON_ERROR), 'Invalid evidence context.'];
        yield 'no reports' => [json_encode(array_diff_key($valid, ['reports' => true]), JSON_THROW_ON_ERROR), 'Invalid evidence reports.'];
        // The context is read before the reports.
        yield 'no context and no reports' => [json_encode(array_diff_key($valid, ['context' => true, 'reports' => true]), JSON_THROW_ON_ERROR), 'Invalid evidence context.'];
        yield 'an SBOM' => ['{"bomFormat":"CycloneDX","specVersion":"1.5","components":[]}', 'Invalid evidence context.'];
    }

    /** @return list<string> How the audit of each scope ended, in the order of the scopes */
    private static function audits(DependencyReview $review): array
    {
        return array_map(static fn(ScopeSummary $scope): string => $scope->auditState()->value, $review->scopes);
    }

    /**
     * @param array<string, list<SecurityFinding>> $findings Findings by provider
     * @param array<string, ScanStatus> $statuses Status of a provider that did not complete
     */
    private static function evidence(array $findings, array $statuses = [], bool $dirty = false): string
    {
        $entries = array_map(
            static fn(string $id): array => ['id' => $id, 'version' => '1.0.0', 'sha256' => str_repeat('a', 64), 'path' => '/opt/' . $id, 'timeout_ms' => 1000, 'output_bytes' => 1024],
            array_keys($findings),
        );
        $configuration = SecurityConfiguration::fromJson(json_encode(['schema_version' => '1.0', 'required' => array_keys($findings), 'providers' => $entries], JSON_THROW_ON_ERROR));
        $policy = SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => 'high']);
        $context = new EvidenceContext($configuration, $policy, new ScannedSource(GitRevision::from(self::REVISION), Sha256::from(str_repeat('b', 64)), $dirty), RunId::random());
        $scope = SecurityEvidence::scope($context);
        $reports = [];
        foreach ($findings as $id => $list) {
            $reports[] = new ProviderScanReport(new ReportOrigin($id, Versions::of('1.0.0'), Sha256::from(str_repeat('a', 64)), $scope), $statuses[$id] ?? ScanStatus::Complete, $list);
        }

        return SecurityEvidence::create($context, $reports);
    }

    private function finding(string $provider, string $package, string $rule, string $severity, ?string $cve = null): SecurityFinding
    {
        return SecurityFindingReader::read([
            'schema_version' => '1.0', 'provider' => $provider, 'provider_version' => '1.0.0', 'provider_sha256' => str_repeat('a', 64),
            'category' => 'sca', 'subject_kind' => 'package', 'subject' => $package, 'line' => null, 'rule' => $rule, 'occurrence' => $rule,
            'severity' => $severity, 'confidence' => 'unknown', 'cve' => $cve, 'cwe' => null, 'cvss_tenths' => null, 'cvss_vector' => null,
        ]);
    }

    /**
     * The inventory of a small project; by default one with every scope, license state and an unresolved requirement.
     * @param list<array<string, mixed>>|null $components
     * @param list<string> $unresolved Unresolved requirements of the project itself
     */
    private function inventory(?array $components = null, array $unresolved = ['vendor/absent']): DependencyInventory
    {
        $components ??= [
            self::component('vendor/http', '2.1.0', ['runtime'], ['MIT'], [], ['vendor/missing']),
            self::component('vendor/uri', '1.4.2', ['runtime'], ['MIT', 'Apache-2.0']),
            self::component('vendor/closed', '3.0.0', ['runtime'], [], ['proprietary', 'Custom (see LICENSE)']),
            self::component('vendor/assert', '1.0.1', ['development', 'toolchain'], []),
            self::component('vendor/uri', '2.0.0', ['toolchain'], ['MIT']),
            self::component('vendor/tool', '3.0.0', ['toolchain'], ['MIT']),
        ];
        $properties = array_map(static fn(string $requirement): array => ['name' => 'kariricode:devkit:unresolvedRequirement', 'value' => $requirement], $unresolved);

        return DependencyInventory::fromCycloneDx(json_encode([
            'bomFormat' => 'CycloneDX',
            'specVersion' => '1.5',
            'metadata' => [
                'component' => ['group' => 'acme', 'name' => 'shop', 'version' => '1.0.0', 'properties' => $properties],
                'properties' => [['name' => 'kariricode:devkit:toolchain', 'value' => 'inventoried']],
            ],
            'components' => $components,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $licenses SPDX identifiers
     * @param list<string> $named Declared license texts that are not SPDX identifiers
     * @param list<string> $unresolved
     * @return array<string, mixed>
     */
    private static function component(string $name, string $version, array $scopes, array $licenses, array $named = [], array $unresolved = []): array
    {
        [$group, $short] = explode('/', $name, 2);
        $properties = array_map(static fn(string $scope): array => ['name' => 'kariricode:devkit:scope', 'value' => $scope], $scopes);
        foreach ($unresolved as $requirement) {
            $properties[] = ['name' => 'kariricode:devkit:unresolvedRequirement', 'value' => $requirement];
        }

        return [
            'group' => $group, 'name' => $short, 'version' => $version, 'properties' => $properties,
            'licenses' => [
                ...array_map(static fn(string $id): array => ['license' => ['id' => $id]], $licenses),
                ...array_map(static fn(string $text): array => ['license' => ['name' => $text]], $named),
            ],
        ];
    }
}
