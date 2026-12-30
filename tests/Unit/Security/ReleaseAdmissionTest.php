<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ReleaseAdmission;
use KaririCode\Devkit\Security\ReleaseAdmissionReport;
use KaririCode\Devkit\Security\ReleaseRecords;
use KaririCode\Devkit\Security\ReportOrigin;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingReader;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityPolicyReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReleaseAdmission::class)]
#[CoversClass(ReleaseAdmissionReport::class)]
#[CoversClass(ReleaseRecords::class)]
final class ReleaseAdmissionTest extends TestCase
{
    private const string REVISION = 'eb14bc4cb0cf759a6d22870cbfe545a08c69852e';
    private const string DIGEST = '5f70bf18a086007016e948b04aed3b82103a36bea41755b6cddfaf10ace3c6ef';
    private const string TOOL = 'd7c84653fee9e492ca7da25ba8619635e9d7b6d6d7ce3f1f0e0dea67bb61675c';
    private const string BUNDLE = '1b85551b3538a7e99af1c86785d11c4cad6c55cc5c245578cb9c59403f14593a';
    private const string SIGNER = 'https://github.com/acme/shop/.github/workflows/ci.yml@refs/heads/main';
    private const string RUN = 'https://github.com/acme/shop/actions/runs/48110666323/attempts/1';
    private const array ARTIFACT = ['name' => 'kcode.phar', 'sha256' => self::DIGEST, 'bytes' => 1_048_576];
    private const array EXPECTED = ['repository' => 'acme/shop', 'revision' => self::REVISION, 'ref' => 'refs/heads/main', 'workflow' => '.github/workflows/ci.yml'];
    private const array ATTESTED = ['revision' => self::REVISION, 'ref' => 'refs/heads/main', 'signer' => self::SIGNER, 'run' => self::RUN];
    private const array VERIFIED = ['status' => 'passed', 'reason' => 'verified', 'attested' => self::ATTESTED];
    private const array AUDITS = ['composer-audit' => [], 'composer-audit-toolchain' => []];
    private const array PASSED = [
        'artifact-integrity' => 'passed sha256-match',
        'provenance' => 'passed verified',
        'security-scan' => 'passed no-blocking-findings',
        'dependency-inventory' => 'passed complete',
        'license-review' => 'reported all-identified',
    ];

    #[Test]
    public function admitsAnAttestedArtifactWithCompleteEvidence(): void
    {
        $evidence = self::evidence();
        $sbom = self::sbom();

        $admission = ReleaseAdmission::evaluate(self::ARTIFACT, self::EXPECTED, new ReleaseRecords(self::DIGEST . "  kcode.phar\n", $this->provenance(), $sbom, $evidence));

        $this->assertSame('admitted', $admission->result);
        $this->assertSame(0, $admission->exitCode());
        $this->assertSame(self::PASSED, $this->controls($admission));
        $this->assertSame([null, null, null, null, null], array_column($admission->controls, 'remediation'));
        $this->assertSame(
            [
                'schema_version' => '1.0',
                'result' => 'admitted',
                'artifact' => self::ARTIFACT,
                'expected' => self::EXPECTED,
                'controls' => $admission->controls,
                'provenance' => ['tool_sha256' => self::TOOL, 'bundle_sha256' => self::BUNDLE, 'attested' => self::ATTESTED],
                'evidence' => ['sha256' => $evidence['sha256'], 'findings' => 0, 'blocking' => 0],
                'inventory' => [
                    'sbom_sha256' => hash('sha256', $sbom),
                    'subject' => ['name' => 'acme/shop', 'version' => '1.0.0'],
                    'toolchain' => 'inventoried',
                    'scopes' => [
                        'runtime' => ['packages' => 1, 'license_identified' => 1, 'license_unidentified' => 0, 'license_missing' => 0, 'packages_with_findings' => 0, 'audit' => 'complete'],
                        'development' => ['packages' => 1, 'license_identified' => 1, 'license_unidentified' => 0, 'license_missing' => 0, 'packages_with_findings' => 0, 'audit' => 'complete'],
                        'toolchain' => ['packages' => 2, 'license_identified' => 2, 'license_unidentified' => 0, 'license_missing' => 0, 'packages_with_findings' => 0, 'audit' => 'complete'],
                    ],
                    'unresolved_requirements' => 0,
                    'unmatched_findings' => 0,
                ],
            ],
            ReleaseAdmissionReport::record($admission),
        );
    }

    /** @param array<string, list<SecurityFinding>> $findings
     * @param list<string> $required
     */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('incompleteKaririCodeFloor')]
    public function officialReleaseRefusesIncompleteSecurityFloor(array $findings, array $required, string $severity): void
    {
        $admission = $this->officialAdmission(self::evidence($findings, severity: $severity, required: $required));

        $this->assertSame('incomplete', $admission->result);
        $this->assertSame(2, $admission->exitCode());
    }

    /** @return iterable<string, array{array<string, list<SecurityFinding>>, list<string>, string}> */
    public static function incompleteKaririCodeFloor(): iterable
    {
        $complete = self::AUDITS + ['psalm-taint' => [], 'gitleaks' => [], 'semgrep' => [], 'semgrep-config' => []];
        foreach (array_keys($complete) as $id) {
            $missing = array_diff_key($complete, [$id => true]);
            yield 'missing ' . $id => [$missing, array_keys($missing), 'medium'];
            yield 'optional ' . $id => [$complete, array_keys($missing), 'medium'];
        }
        yield 'threshold above medium' => [$complete, array_keys($complete), 'high'];
        yield 'no configuration rule engine' => [
            self::AUDITS + ['psalm-taint' => [], 'gitleaks' => [], 'opengrep' => []],
            ['composer-audit', 'composer-audit-toolchain', 'psalm-taint', 'gitleaks', 'opengrep'],
            'medium',
        ];
    }

    #[Test]
    #[DataProvider('completeKaririCodeFloor')]
    public function officialReleaseAdmitsCompleteSecurityFloor(string $code, string $config, string $severity): void
    {
        $evidence = self::evidence(self::AUDITS + ['psalm-taint' => [], 'gitleaks' => [], $code => [], $config => []], severity: $severity);
        $admission = $this->officialAdmission($evidence);

        $this->assertSame('admitted', $admission->result);
        $this->assertSame(0, $admission->exitCode());
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function completeKaririCodeFloor(): iterable
    {
        foreach (['semgrep', 'opengrep'] as $code) {
            foreach (['semgrep-config', 'opengrep-config'] as $config) {
                foreach (['medium', 'low', 'info'] as $severity) {
                    yield "$code/$config/$severity" => [$code, $config, $severity];
                }
            }
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function officialReleaseRefusesAnOmittedToolchainInventory(): void
    {
        $evidence = self::evidence(self::AUDITS + ['psalm-taint' => [], 'gitleaks' => [], 'semgrep' => [], 'semgrep-config' => []], severity: 'medium');
        $admission = $this->officialAdmission($evidence, self::sbom([self::component('vendor/http', '2.1.0', ['runtime'], ['MIT'])], toolchain: 'not-inventoried'));

        $this->assertSame('incomplete', $admission->result);
        $this->assertSame('incomplete security-floor-incomplete', $this->controls($admission)['security-scan']);
    }

    #[Group('fail-closed')]
    #[Test]
    public function officialReleaseDoesNotSubstituteAnEngineForAnotherRequiredEngine(): void
    {
        $providers = self::AUDITS + ['psalm-taint' => [], 'gitleaks' => [], 'semgrep' => [], 'opengrep' => [], 'opengrep-config' => []];
        $evidence = self::evidence($providers, ['semgrep' => ScanStatus::Error], severity: 'medium');
        $admission = $this->officialAdmission($evidence);

        $this->assertSame('incomplete', $admission->result);
        $this->assertSame('incomplete scan-incomplete', $this->controls($admission)['security-scan']);
    }

    /** @param array{bytes: string|null, sha256: string, configuration: SecurityConfiguration|null, policy: SecurityPolicy|null} $evidence */
    private function officialAdmission(array $evidence, ?string $sbom = null): ReleaseAdmission
    {
        $expected = ['repository' => 'kArIrIcOdE-pHp/devkit'] + self::EXPECTED;
        $attested = ['signer' => 'https://github.com/KaririCode-PHP/devkit/.github/workflows/ci.yml@refs/heads/main', 'run' => 'https://github.com/KaririCode-PHP/devkit/actions/runs/48110666323/attempts/1'] + self::ATTESTED;
        $provenance = $this->provenance(['attested' => $attested] + self::VERIFIED);

        return ReleaseAdmission::evaluate(self::ARTIFACT, $expected, new ReleaseRecords(self::DIGEST . "  kcode.phar\n", $provenance, $sbom ?? self::sbom(), $evidence));
    }

    #[Test]
    public function summarizesAnAdmission(): void
    {
        $evidence = self::evidence();
        $sbom = self::sbom();
        $revision = self::REVISION;
        $artifactDigest = self::DIGEST;
        $evidenceDigest = $evidence['sha256'];
        $sbomDigest = hash('sha256', $sbom);
        $signer = self::SIGNER;
        $run = self::RUN;

        $this->assertSame(<<<TEXT
            Release admission of kcode.phar
            Artifact: SHA-256 {$artifactDigest}, 1048576 bytes.
            Expected: acme/shop at revision {$revision} on refs/heads/main, built by .github/workflows/ci.yml.
            Attested: revision {$revision} on refs/heads/main, signed by {$signer}, run {$run}.
            Evidence: SHA-256 {$evidenceDigest}, 0 finding(s), 0 blocking.
            Inventory: acme/shop 1.0.0, 3 package(s), toolchain inventoried; SBOM SHA-256 {$sbomDigest}.

              CONTROL                RESULT       REASON
              artifact-integrity     passed       sha256-match
              provenance             passed       verified
              security-scan          passed       no-blocking-findings
              dependency-inventory   passed       complete
              license-review         reported     all-identified

              SCOPE        PACKAGES SPDX LICENSE OTHER LICENSE NO LICENSE WITH FINDINGS  DEPENDENCY AUDIT
              runtime             1            1             0          0             0  complete
              development         1            1             0          0             0  complete
              toolchain           2            2             0          0             0  complete

            Result: admitted. Every control passed for this artifact and the expected source.

            An admission says the artifact is the attested build of the expected source and that its evidence is
            complete under the owner policy. It is not proof of security, the license review is not a statement
            of compliance, and no SLSA level is claimed.

            TEXT, ReleaseAdmission::evaluate(self::ARTIFACT, self::EXPECTED, new ReleaseRecords(self::DIGEST . "  kcode.phar\n", $this->provenance(), $sbom, $evidence))->summary());
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsAnArtifactThatIsNotTheOneTheChecksumWasWrittenFor(): void
    {
        $admission = $this->admission(checksum: str_repeat('0', 64) . "  kcode.phar\n", provenance: ['status' => 'failed', 'reason' => 'not-verified', 'attested' => null]);

        $this->assertSame('rejected', $admission->result);
        $this->assertSame(1, $admission->exitCode());
        $this->assertSame(array_replace(self::PASSED, ['artifact-integrity' => 'failed sha256-mismatch', 'provenance' => 'failed not-verified']), $this->controls($admission));
        $summary = $admission->summary();
        $this->assertStringContainsString("\nAttested: no verified attestation.\n", $summary);
        $this->assertStringContainsString(
            "\nResult: rejected. Every control was evaluated and at least one failed. Do not publish this artifact.\n\nWhat to do:\n"
            . "  artifact-integrity: The artifact is not the file the checksum was written for. Do not publish it: take the artifact and its checksum from the same build, or build again.\n"
            . '  provenance: The attestation does not verify for this artifact and repository: the artifact was changed after it was attested,',
            $summary,
        );
    }

    #[Test]
    #[DataProvider('checksums')]
    public function readsTheChecksumOfTheArtifactFromSha256sumOutput(?string $checksum, string $expected): void
    {
        $this->assertSame($expected, $this->controls($this->admission(checksum: $checksum))['artifact-integrity']);
    }

    /** @return iterable<string, array{string|null, string}> */
    public static function checksums(): iterable
    {
        $entry = self::DIGEST . '  kcode.phar';
        $other = str_repeat('0', 64);

        yield 'binary mode' => [self::DIGEST . " *kcode.phar\n", 'passed sha256-match'];
        yield 'no final newline' => [$entry, 'passed sha256-match'];
        yield 'CRLF line ends' => [$entry . "\r\n", 'passed sha256-match'];
        yield 'among other files' => [$other . "  kcode.phar.asc\n" . $entry . "\n" . $other . "  build/kcode.phar\n\n", 'passed sha256-match'];
        yield 'another digest' => [$other . "  kcode.phar\n", 'failed sha256-mismatch'];
        yield 'no file' => [null, 'incomplete checksum-not-admitted'];
        yield 'empty' => ['', 'incomplete checksum-not-admitted'];
        yield 'no entry for the artifact' => [self::DIGEST . "  other.phar\n", 'incomplete checksum-not-admitted'];
        yield 'the artifact in a directory' => [self::DIGEST . "  build/kcode.phar\n", 'incomplete checksum-not-admitted'];
        yield 'two entries for the artifact' => [$entry . "\n" . $other . "  kcode.phar\n", 'incomplete checksum-not-admitted'];
        yield 'a bare digest' => [self::DIGEST . "\n", 'incomplete checksum-not-admitted'];
        yield 'an uppercase digest' => [strtoupper(self::DIGEST) . "  kcode.phar\n", 'incomplete checksum-not-admitted'];
        yield 'a line that is no entry' => [$entry . "\nkcode.phar: OK\n", 'incomplete checksum-not-admitted'];
        yield 'BSD style' => ['SHA256 (kcode.phar) = ' . self::DIGEST . "\n", 'incomplete checksum-not-admitted'];
    }

    #[Group('fail-closed')]
    #[Test]
    public function isIncompleteForAnArtifactThatCannotBeReadAndSaysSoOnce(): void
    {
        $admission = $this->admission(artifact: ['name' => 'kcode.phar', 'sha256' => null, 'bytes' => null], provenance: null);

        $this->assertSame('incomplete', $admission->result);
        $this->assertSame(2, $admission->exitCode());
        $this->assertSame(array_replace(self::PASSED, ['artifact-integrity' => 'incomplete artifact-unreadable', 'provenance' => 'incomplete artifact-unreadable']), $this->controls($admission));
        $summary = $admission->summary();
        $this->assertStringContainsString("\nArtifact: not readable.\n", $summary);
        $this->assertSame(1, substr_count($summary, 'The artifact could not be read.'));
        $this->assertStringContainsString("\nResult: incomplete. At least one control could not be evaluated. That is not an admission.\n\nWhat to do:\n  artifact-integrity: The artifact could not be read.", $summary);
    }

    #[Group('fail-closed')]
    #[Test]
    public function isIncompleteWithoutAnAttestation(): void
    {
        $admission = $this->admission(provenance: null, bundle: null);

        $this->assertSame('incomplete', $admission->result);
        $this->assertSame(array_replace(self::PASSED, ['provenance' => 'incomplete bundle-missing']), $this->controls($admission));
        $this->assertSame(['tool_sha256' => self::TOOL, 'bundle_sha256' => null, 'attested' => null], ReleaseAdmissionReport::record($admission)['provenance']);
        $this->assertStringContainsString('  provenance: No attestation was read. Pass the Sigstore bundle the build workflow wrote for this artifact', $admission->summary());
    }

    #[Test]
    #[DataProvider('verifications')]
    public function takesTheResultOfTheProvenanceVerification(string $status, string $reason, string $result, string $advice): void
    {
        $attested = ['revision' => str_repeat('1', 40), 'ref' => null, 'signer' => self::SIGNER, 'run' => null];

        $admission = $this->admission(provenance: ['status' => $status, 'reason' => $reason, 'attested' => 'failed' === $status ? $attested : null]);

        $this->assertSame($result, $admission->result);
        $this->assertSame(array_replace(self::PASSED, ['provenance' => $status . ' ' . $reason]), $this->controls($admission));
        $this->assertStringContainsString("\n  provenance: " . $advice, $admission->summary());
        if ('failed' === $status) {
            $this->assertStringContainsString(\sprintf("\nAttested: revision %s on (not shown), signed by %s, run (not shown).\n", str_repeat('1', 40), self::SIGNER), $admission->summary());
        }
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function verifications(): iterable
    {
        $other = 'The verified attestation is not SLSA build provenance of these bytes, issued by GitHub Actions for the expected repository on a GitHub-hosted runner.';

        yield 'not-verified' => ['failed', 'not-verified', 'rejected', 'The attestation does not verify for this artifact and repository'];
        yield 'revision-mismatch' => ['failed', 'revision-mismatch', 'rejected', 'The attestation was issued for another source revision than --revision.'];
        yield 'ref-mismatch' => ['failed', 'ref-mismatch', 'rejected', 'The attestation was issued for another ref than --ref.'];
        yield 'workflow-mismatch' => ['failed', 'workflow-mismatch', 'rejected', 'The attestation was not signed by the workflow file --workflow names, at the expected ref and revision.'];
        foreach (['predicate-mismatch', 'subject-mismatch', 'issuer-mismatch', 'repository-mismatch', 'runner-mismatch'] as $reason) {
            yield $reason => ['failed', $reason, 'rejected', $other];
        }
        yield 'unsupported-platform' => ['incomplete', 'unsupported-platform', 'incomplete', 'Provenance is verified on Linux only.'];
        yield 'tool-not-admitted' => ['incomplete', 'tool-not-admitted', 'incomplete', 'The GitHub CLI was not admitted.'];
        yield 'tool-timeout' => ['incomplete', 'tool-timeout', 'incomplete', 'The GitHub CLI exceeded its time limit of two minutes.'];
        yield 'tool-error' => ['incomplete', 'tool-error', 'incomplete', 'The GitHub CLI could not be run or ended unexpectedly.'];
        yield 'trust-roots-unavailable' => ['incomplete', 'trust-roots-unavailable', 'incomplete', 'The Sigstore trust roots could not be fetched.'];
        yield 'unsupported-output' => ['incomplete', 'unsupported-output', 'incomplete', 'The GitHub CLI reported the verification in a form this DevKit release does not read.'];
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsFindingsThatBlockUnderThePolicy(): void
    {
        $evidence = self::evidence([
            'composer-audit' => [$this->finding('composer-audit', 'vendor/http', 'PKSA-aaaa-bbbb-cccc', 'critical'), $this->finding('composer-audit', 'vendor/assert', 'PKSA-dddd-eeee-ffff', 'low')],
            'composer-audit-toolchain' => [$this->finding('composer-audit-toolchain', 'vendor/tool', 'PKSA-gggg-hhhh-iiii', 'high')],
        ]);

        $admission = $this->admission(evidence: $evidence);

        $this->assertSame('rejected', $admission->result);
        $this->assertSame(array_replace(self::PASSED, ['security-scan' => 'failed blocking-findings']), $this->controls($admission));
        $this->assertSame(['sha256' => $evidence['sha256'], 'findings' => 3, 'blocking' => 2], $admission->evidence);
        $summary = $admission->summary();
        $this->assertStringContainsString(\sprintf("\nEvidence: SHA-256 %s, 3 finding(s), 2 blocking.\n", $evidence['sha256']), $summary);
        $this->assertStringContainsString("\n  runtime             1            1             0          0             1  complete\n", $summary);
        $this->assertStringContainsString("\n  security-scan: The scan holds findings that block under the policy.", $summary);
    }

    #[Test]
    public function admitsFindingsThePolicyDoesNotBlock(): void
    {
        $evidence = self::evidence(['composer-audit' => [$this->finding('composer-audit', 'vendor/http', 'PKSA-aaaa-bbbb-cccc', 'medium')], 'composer-audit-toolchain' => []]);

        $admission = $this->admission(evidence: $evidence);

        $this->assertSame('admitted', $admission->result);
        $this->assertSame(['sha256' => $evidence['sha256'], 'findings' => 1, 'blocking' => 0], $admission->evidence);
    }

    /** @param array{bytes: string|null, sha256: string, configuration: SecurityConfiguration|null, policy: SecurityPolicy|null} $evidence */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('unusableEvidence')]
    public function isIncompleteWithoutVerifiedEvidenceOfACompleteScanOfTheRevision(array $evidence, string $reason, string $advice, bool $verified = false): void
    {
        $admission = $this->admission(evidence: $evidence);

        $this->assertSame('incomplete', $admission->result);
        $this->assertSame(array_replace(self::PASSED, ['security-scan' => 'incomplete ' . $reason]), $this->controls($admission));
        $this->assertSame($verified, null !== $admission->evidence);
        $this->assertStringContainsString("\n  security-scan: " . $advice, $admission->summary());
        if (! $verified) {
            $this->assertStringContainsString("\nEvidence: not verified.\n", $admission->summary());
            // Without verified evidence no finding is known, and the inventory says so instead of counting zero.
            $this->assertStringContainsString("\n  runtime             1            1             0          0             -  not assessed\n", $admission->summary());
        }
    }

    /** @return iterable<string, array{0: array{bytes: string|null, sha256: string, configuration: SecurityConfiguration|null, policy: SecurityPolicy|null}, 1: string, 2: string, 3?: bool}> */
    public static function unusableEvidence(): iterable
    {
        $valid = self::evidence();
        $lenient = self::evidence(severity: 'critical');
        $error = ['composer-audit-toolchain' => ScanStatus::Error];

        yield 'no evidence' => [['bytes' => null] + $valid, 'evidence-missing', 'No scan evidence was read.'];
        yield 'no configuration' => [['configuration' => null] + $valid, 'owner-documents-not-admitted', 'The configuration or the policy was not admitted'];
        yield 'no policy' => [['policy' => null] + $valid, 'owner-documents-not-admitted', 'The configuration or the policy was not admitted'];
        yield 'another digest' => [['sha256' => str_repeat('0', 64)] + $valid, 'evidence-digest-mismatch', 'The evidence file is not the one --evidence-sha256 names.'];
        yield 'changed after the digest was taken' => [['bytes' => $valid['bytes'] . ' '] + $valid, 'evidence-digest-mismatch', 'The evidence file is not the one --evidence-sha256 names.'];
        yield 'another revision' => [self::evidence(revision: str_repeat('1', 40)), 'evidence-revision-mismatch', 'The evidence was produced for another revision than --revision.'];
        yield 'uncommitted changes' => [self::evidence(dirty: true), 'evidence-uncommitted-changes', 'The evidence was produced for a checkout with uncommitted changes.'];
        yield 'another policy' => [['policy' => $lenient['policy']] + $valid, 'evidence-not-verified', 'The evidence does not verify under this configuration and policy'];
        yield 'another configuration' => [['configuration' => self::evidence(required: ['composer-audit'])['configuration']] + $valid, 'evidence-not-verified', 'The evidence does not verify under this configuration and policy'];
        yield 'no evidence document' => [['bytes' => '{"reports":[]}', 'sha256' => hash('sha256', '{"reports":[]}')] + $valid, 'evidence-not-verified', 'The evidence does not verify under this configuration and policy'];
        yield 'not JSON' => [['bytes' => 'evidence', 'sha256' => hash('sha256', 'evidence')] + $valid, 'evidence-not-verified', 'The evidence does not verify under this configuration and policy'];
        yield 'a required audit that did not complete' => [self::evidence(statuses: $error), 'scan-incomplete', 'A required provider of the scan is missing or did not complete.', true];
        yield 'a required provider that did not report' => [self::evidence(['composer-audit' => []], required: ['composer-audit', 'composer-audit-toolchain']), 'scan-incomplete', 'A required provider of the scan is missing or did not complete.', true];
        yield 'an optional audit that did not complete' => [self::evidence(statuses: $error, required: ['composer-audit']), 'scan-incomplete', 'A required provider of the scan is missing or did not complete.', true];
        yield 'no audit of the toolchain lock' => [self::evidence(['composer-audit' => []]), 'audit-not-performed', 'The evidence holds no completed dependency audit for every lock of the inventory.', true];
        yield 'no audit of the project lock' => [self::evidence(['composer-audit-toolchain' => []]), 'audit-not-performed', 'The evidence holds no completed dependency audit for every lock of the inventory.', true];
        yield 'no dependency audit at all' => [self::evidence(['semgrep' => []]), 'audit-not-performed', 'The evidence holds no completed dependency audit for every lock of the inventory.', true];

        // The first check that fails names the reason.
        $critical = [SecurityFindingReader::read([
            'schema_version' => '1.0', 'provider' => 'composer-audit', 'provider_version' => '1.0.0', 'provider_sha256' => str_repeat('a', 64),
            'category' => 'sca', 'subject_kind' => 'package', 'subject' => 'vendor/http', 'line' => null, 'rule' => 'PKSA-aaaa-bbbb-cccc', 'occurrence' => 'PKSA-aaaa-bbbb-cccc',
            'severity' => 'critical', 'confidence' => 'unknown', 'cve' => null, 'cwe' => null, 'cvss_tenths' => null, 'cvss_vector' => null,
        ])];
        yield 'no evidence and no configuration' => [['bytes' => null, 'configuration' => null] + $valid, 'evidence-missing', 'No scan evidence was read.'];
        yield 'no policy and another digest' => [['policy' => null, 'sha256' => str_repeat('0', 64)] + $valid, 'owner-documents-not-admitted', 'The configuration or the policy was not admitted'];
        yield 'another digest of evidence of another revision' => [['sha256' => str_repeat('0', 64)] + self::evidence(revision: str_repeat('1', 40)), 'evidence-digest-mismatch', 'The evidence file is not the one --evidence-sha256 names.'];
        yield 'another revision with uncommitted changes' => [self::evidence(revision: str_repeat('1', 40), dirty: true), 'evidence-revision-mismatch', 'The evidence was produced for another revision than --revision.'];
        yield 'uncommitted changes under another policy' => [['policy' => $lenient['policy']] + self::evidence(dirty: true), 'evidence-uncommitted-changes', 'The evidence was produced for a checkout with uncommitted changes.'];
        yield 'blocking findings of a scan whose required audit did not complete' => [
            self::evidence(['composer-audit' => $critical, 'composer-audit-toolchain' => []], $error), 'scan-incomplete', 'A required provider of the scan is missing or did not complete.', true,
        ];
        yield 'blocking findings without an audit of the toolchain lock' => [
            self::evidence(['composer-audit' => $critical]), 'audit-not-performed', 'The evidence holds no completed dependency audit for every lock of the inventory.', true,
        ];
    }

    #[Test]
    public function asksForNoToolchainAuditWhenTheInventoryHasNoToolchain(): void
    {
        $sbom = self::sbom([self::component('vendor/http', '2.1.0', ['runtime'], ['MIT'])], toolchain: 'not-inventoried');

        $admission = $this->admission(sbom: $sbom, evidence: self::evidence(['composer-audit' => []]));

        $this->assertSame('admitted', $admission->result);
        $this->assertStringContainsString("\nInventory: acme/shop 1.0.0, 1 package(s), toolchain not inventoried; SBOM SHA-256 " . hash('sha256', $sbom) . ".\n", $admission->summary());
        $this->assertStringContainsString("\n  toolchain           0            0             0          0             -  not assessed\n", $admission->summary());
    }

    #[Test]
    public function countsTheBlockingFindingsOfEveryProviderOfTheScan(): void
    {
        $source = SecurityFindingReader::read(array_replace(SecurityFindingRecord::fields($this->finding('semgrep', 'vendor/http', 'kcode.php.eval', 'high')), [
            'category' => 'sast', 'subject_kind' => 'source', 'subject' => 'src/Http.php', 'line' => 7,
        ]));

        $admission = $this->admission(evidence: self::evidence(self::AUDITS + ['semgrep' => [$source]]));

        $this->assertSame('rejected', $admission->result);
        $this->assertSame('failed blocking-findings', $this->controls($admission)['security-scan']);
        $this->assertSame(['findings' => 1, 'blocking' => 1], array_diff_key((array) $admission->evidence, ['sha256' => true]));
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('unusableInventories')]
    public function isIncompleteWithoutACompleteInventoryOfTheSameLocks(?string $sbom, string $inventory, string $licenses, string $advice): void
    {
        $evidence = self::evidence(['composer-audit' => [$this->finding('composer-audit', 'vendor/http', 'PKSA-aaaa-bbbb-cccc', 'low')], 'composer-audit-toolchain' => []]);

        $admission = $this->admission(sbom: $sbom, evidence: $evidence);

        $this->assertSame('incomplete', $admission->result);
        $this->assertSame(array_replace(self::PASSED, ['dependency-inventory' => $inventory, 'license-review' => $licenses]), $this->controls($admission));
        $this->assertSame(1, substr_count($admission->summary(), $advice));
        $this->assertSame('incomplete sbom-not-admitted' === $inventory, null === ReleaseAdmissionReport::record($admission)['inventory']);
        $this->assertSame('incomplete sbom-not-admitted' === $inventory, str_contains($admission->summary(), "\nInventory: not admitted.\n"));
    }

    /** @return iterable<string, array{string|null, string, string, string}> */
    public static function unusableInventories(): iterable
    {
        $refused = 'The SBOM was not admitted. Pass the CycloneDX 1.5 file "kcode sbom" of this DevKit release wrote for the candidate revision, of at most 16 MiB.';
        $tool = self::component('vendor/tool', '3.0.0', ['toolchain'], ['MIT']);

        yield 'no SBOM' => [null, 'incomplete sbom-not-admitted', 'incomplete sbom-not-admitted', $refused];
        yield 'another format' => ['{"spdxVersion":"SPDX-2.3"}', 'incomplete sbom-not-admitted', 'incomplete sbom-not-admitted', $refused];
        yield 'an SBOM of another generator' => [
            json_encode(['bomFormat' => 'CycloneDX', 'specVersion' => '1.5', 'metadata' => ['component' => ['name' => 'shop', 'version' => '1.0.0']], 'components' => []], JSON_THROW_ON_ERROR),
            'incomplete sbom-not-admitted', 'incomplete sbom-not-admitted', $refused,
        ];
        yield 'an unresolved requirement of the project' => [
            self::sbom(unresolved: ['vendor/absent']), 'incomplete unresolved-requirements', 'reported all-identified',
            'The inventory holds requirements no locked package satisfies',
        ];
        yield 'an unresolved requirement of a package' => [
            self::sbom([self::component('vendor/http', '2.1.0', ['runtime'], ['MIT'], [], ['vendor/missing']), $tool]), 'incomplete unresolved-requirements', 'reported all-identified',
            'The inventory holds requirements no locked package satisfies',
        ];
        yield 'findings for a package the SBOM does not list' => [
            self::sbom([self::component('vendor/other', '1.0.0', ['runtime'], ['MIT']), $tool]), 'incomplete evidence-mismatch', 'reported all-identified',
            'The evidence holds findings for packages the SBOM does not list',
        ];
        yield 'findings for a package of another scope' => [
            self::sbom([self::component('vendor/http', '2.1.0', ['toolchain'], ['MIT']), self::component('vendor/library', '1.0.0', ['runtime'], ['MIT'])]),
            'incomplete evidence-mismatch', 'reported all-identified', 'The evidence holds findings for packages the SBOM does not list',
        ];
        yield 'an unresolved requirement and findings for a package the SBOM does not list' => [
            self::sbom([self::component('vendor/other', '1.0.0', ['runtime'], ['MIT']), $tool], unresolved: ['vendor/absent']), 'incomplete unresolved-requirements', 'reported all-identified',
            'The inventory holds requirements no locked package satisfies',
        ];
    }

    #[Test]
    public function admitsAnInventoryWithoutPackagesAndCountsBytesItWasNotGiven(): void
    {
        $admission = $this->admission(artifact: ['name' => 'kcode.phar', 'sha256' => self::DIGEST, 'bytes' => null], sbom: self::sbom([]));

        $this->assertSame('admitted', $admission->result);
        $this->assertSame(self::PASSED, $this->controls($admission));
        $this->assertStringContainsString(\sprintf("\nArtifact: SHA-256 %s, 0 bytes.\n", self::DIGEST), $admission->summary());
        $this->assertStringContainsString("\nInventory: acme/shop 1.0.0, 0 package(s), toolchain inventoried;", $admission->summary());
    }

    #[Test]
    public function reportsLicensesThatAreNotIdentifiedWithoutJudgingThem(): void
    {
        $sbom = self::sbom([
            self::component('vendor/http', '2.1.0', ['runtime'], ['MIT']),
            self::component('vendor/closed', '3.0.0', ['runtime'], [], ['proprietary']),
            self::component('vendor/tool', '3.0.0', ['toolchain'], []),
        ]);

        $admission = $this->admission(sbom: $sbom);

        $this->assertSame('admitted', $admission->result);
        $this->assertSame(array_replace(self::PASSED, ['license-review' => 'reported not-all-identified']), $this->controls($admission));
        $this->assertNull($admission->controls[4]['remediation']);
        $this->assertStringContainsString("\n  runtime             2            1             1          0             0  complete\n", $admission->summary());
        $this->assertStringContainsString("\n  toolchain           1            0             0          1             0  complete\n", $admission->summary());
    }

    #[Group('fail-closed')]
    #[Test]
    public function isIncompleteRatherThanRejectedWhenAControlFailedAndAnotherCouldNotBeEvaluated(): void
    {
        $admission = $this->admission(checksum: str_repeat('0', 64) . "  kcode.phar\n", sbom: null);

        $this->assertSame('incomplete', $admission->result);
        $this->assertSame(2, $admission->exitCode());
        $this->assertSame(
            array_replace(self::PASSED, ['artifact-integrity' => 'failed sha256-mismatch', 'dependency-inventory' => 'incomplete sbom-not-admitted', 'license-review' => 'incomplete sbom-not-admitted']),
            $this->controls($admission),
        );
        $this->assertStringContainsString("\nWhat to do:\n  artifact-integrity: The artifact is not the file the checksum was written for.", $admission->summary());
        $this->assertStringContainsString("\n  dependency-inventory: The SBOM was not admitted.", $admission->summary());
        $this->assertStringNotContainsString("\n  license-review: ", $admission->summary());
    }

    #[Test]
    public function givesEveryControlThatDidNotPassItsFixedAdvice(): void
    {
        $admission = $this->admission(artifact: ['name' => 'kcode.phar', 'sha256' => null, 'bytes' => null], provenance: null, sbom: null, evidence: ['bytes' => null] + self::evidence());

        foreach ($admission->controls as $control) {
            $this->assertSame('incomplete', $control['status']);
            $this->assertIsString($control['remediation']);
            $this->assertMatchesRegularExpression('/\A[\x20-\x7E]{20,400}\z/', $control['remediation']);
        }
        $this->assertNull($admission->evidence);
        $this->assertNull($admission->review);
    }

    /**
     * @param array{name: string, sha256: string|null, bytes: int|null} $artifact
     * @param array{status: string, reason: string, attested: array{revision: string|null, ref: string|null, signer: string|null, run: string|null}|null}|null $provenance
     * @param array{bytes: string|null, sha256: string, configuration: SecurityConfiguration|null, policy: SecurityPolicy|null}|null $evidence
     */
    private function admission(
        array $artifact = self::ARTIFACT,
        ?string $checksum = self::DIGEST . "  kcode.phar\n",
        ?array $provenance = self::VERIFIED,
        ?string $bundle = self::BUNDLE,
        ?string $sbom = '',
        ?array $evidence = null,
    ): ReleaseAdmission {
        return ReleaseAdmission::evaluate($artifact, self::EXPECTED, new ReleaseRecords($checksum, $this->provenance($provenance, $bundle), '' === $sbom ? self::sbom() : $sbom, $evidence ?? self::evidence()));
    }

    /**
     * @param array{status: string, reason: string, attested: array{revision: string|null, ref: string|null, signer: string|null, run: string|null}|null}|null $result
     * @return array{tool_sha256: string, bundle_sha256: string|null, result: array{status: string, reason: string, attested: array{revision: string|null, ref: string|null, signer: string|null, run: string|null}|null}|null}
     */
    private function provenance(?array $result = self::VERIFIED, ?string $bundle = self::BUNDLE): array
    {
        return ['tool_sha256' => self::TOOL, 'bundle_sha256' => $bundle, 'result' => $result];
    }

    /** @return array<string, string> Status and reason by control, in the order of the report */
    private function controls(ReleaseAdmission $admission): array
    {
        $controls = [];
        foreach ($admission->controls as $control) {
            $controls[$control['id']] = $control['status'] . ' ' . $control['reason'];
        }

        return $controls;
    }

    /**
     * Evidence of a scan, with the owner documents it verifies under.
     * @param array<string, list<SecurityFinding>> $findings Findings by provider
     * @param array<string, ScanStatus> $statuses Status of a provider that did not complete
     * @param list<string>|null $required Required providers; by default every provider that reported
     * @return array{bytes: string, sha256: string, configuration: SecurityConfiguration, policy: SecurityPolicy}
     */
    private static function evidence(array $findings = self::AUDITS, array $statuses = [], string $revision = self::REVISION, bool $dirty = false, string $severity = 'high', ?array $required = null): array
    {
        $ids = array_values(array_unique([...array_keys($findings), ...($required ?? [])]));
        $entries = array_map(
            static fn(string $id): array => ['id' => $id, 'version' => '1.0.0', 'sha256' => str_repeat('a', 64), 'path' => '/opt/' . $id, 'timeout_ms' => 1000, 'output_bytes' => 1024],
            $ids,
        );
        $configuration = SecurityConfiguration::fromJson(json_encode(['schema_version' => '1.0', 'required' => $required ?? array_keys($findings), 'providers' => $entries], JSON_THROW_ON_ERROR));
        $policy = SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => $severity]);
        $context = new EvidenceContext($configuration, $policy, new ScannedSource($revision, str_repeat('b', 64), $dirty), str_repeat('c', 32));
        $scope = SecurityEvidence::scope($context);
        $reports = [];
        foreach ($findings as $id => $list) {
            $reports[] = new ProviderScanReport(new ReportOrigin($id, '1.0.0', str_repeat('a', 64), $scope), $statuses[$id] ?? ScanStatus::Complete, $list);
        }
        $bytes = SecurityEvidence::create($context, $reports);

        return ['bytes' => $bytes, 'sha256' => hash('sha256', $bytes), 'configuration' => $configuration, 'policy' => $policy];
    }

    private function finding(string $provider, string $package, string $rule, string $severity): SecurityFinding
    {
        return SecurityFindingReader::read([
            'schema_version' => '1.0', 'provider' => $provider, 'provider_version' => '1.0.0', 'provider_sha256' => str_repeat('a', 64),
            'category' => 'sca', 'subject_kind' => 'package', 'subject' => $package, 'line' => null, 'rule' => $rule, 'occurrence' => $rule,
            'severity' => $severity, 'confidence' => 'unknown', 'cve' => null, 'cwe' => null, 'cvss_tenths' => null, 'cvss_vector' => null,
        ]);
    }

    /**
     * The SBOM of a small project; by default a runtime package, a development package that is also a tool, and a tool.
     * @param list<array<string, mixed>>|null $components
     * @param list<string> $unresolved Unresolved requirements of the project itself
     */
    private static function sbom(?array $components = null, string $toolchain = 'inventoried', array $unresolved = []): string
    {
        $components ??= [
            self::component('vendor/http', '2.1.0', ['runtime'], ['MIT']),
            self::component('vendor/assert', '1.0.1', ['development', 'toolchain'], ['BSD-3-Clause']),
            self::component('vendor/tool', '3.0.0', ['toolchain'], ['MIT']),
        ];
        $properties = array_map(static fn(string $requirement): array => ['name' => 'kariricode:devkit:unresolvedRequirement', 'value' => $requirement], $unresolved);

        return json_encode([
            'bomFormat' => 'CycloneDX',
            'specVersion' => '1.5',
            'metadata' => [
                'component' => ['group' => 'acme', 'name' => 'shop', 'version' => '1.0.0', 'properties' => $properties],
                'properties' => [['name' => 'kariricode:devkit:toolchain', 'value' => $toolchain]],
            ],
            'components' => $components,
        ], JSON_THROW_ON_ERROR);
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
