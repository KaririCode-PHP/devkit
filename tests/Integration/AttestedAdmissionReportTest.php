<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Architecture\AdmissionEvaluator;
use KaririCode\Devkit\Architecture\AssessmentPipeline;
use KaririCode\Devkit\Architecture\AttestedAdmissionReport;
use KaririCode\Devkit\Architecture\AttestedAssessment;
use KaririCode\Devkit\Architecture\ExecutableAdmissionGate;
use KaririCode\Devkit\Architecture\ObservationProvenance;
use KaririCode\Devkit\Architecture\TrustedExecutionContext;
use KaririCode\Devkit\Security\ArtifactAttestation;
use KaririCode\Devkit\Security\Workspace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Exercise the complete report path with a stand-in for the two GitHub CLI operations. */
#[CoversClass(AttestedAdmissionReport::class)]
#[CoversClass(ExecutableAdmissionGate::class)]
#[CoversClass(AttestedAssessment::class)]
#[CoversClass(ObservationProvenance::class)]
#[CoversClass(AssessmentPipeline::class)]
#[CoversClass(AdmissionEvaluator::class)]
final class AttestedAdmissionReportTest extends TestCase
{
    private const string CATALOG = '{"schemaVersion":"0.1","requirements":[{"id":"I1"},{"id":"I2"}]}';
    private const array SIGNER = [
        'repository' => 'owner/trusted',
        'revision' => '0123456789abcdef0123456789abcdef01234567',
        'ref' => 'refs/heads/main',
        'workflow' => '.github/workflows/assessment.yml',
    ];

    private string $directory;

    protected function setUp(): void
    {
        if ('Linux' !== PHP_OS_FAMILY) {
            self::markTestSkipped('The attestation verifier requires Linux.');
        }
        $directory = Workspace::create('kcode-assessment-');
        self::assertNotNull($directory);
        $this->directory = $directory;
        file_put_contents($directory . '/gh', <<<'SH'
            #!/bin/sh
            echo "$1 $2" >> "$(dirname "$0")/calls"
            case "$1 $2" in
              'attestation trusted-root') echo '{"mediaType":"fixture"}' ;;
              'attestation verify') test -s "$3" && test -s "$9" && cat "$7" ;;
              *) exit 1 ;;
            esac
            SH);
        chmod($directory . '/gh', 0o700);
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            Workspace::remove($this->directory);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function unauthorizedContextAloneCannotSatisfyThePlan(): void
    {
        $entry = $this->entry();
        $entry['expected']['execution']['runId'] = 'run-2';
        $this->assertReport(entries: [$entry], code: 2, verdict: 'inconclusive', invalid: 1, incomplete: ['I1']);
        self::assertFileDoesNotExist($this->directory . '/calls');
    }

    #[Test]
    #[Group('fail-closed')]
    public function unverifiedEvidenceCannotReplaceAnOtherwiseCompleteResult(): void
    {
        $entry = $this->entry(attestedDigest: hash('sha256', 'other'));
        $this->assertReport(entries: [$this->entry(), $entry], code: 2, verdict: 'inconclusive', invalid: 1);
    }

    #[Test]
    public function admitsCompleteEvidenceBoundToThePolicyAndRun(): void
    {
        $this->assertReport(entries: [$this->entry()], code: 0, verdict: 'admitted');
        self::assertSame("attestation trusted-root\nattestation verify\n", file_get_contents($this->directory . '/calls'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectsACounterexampleEvenAlongsideInvalidEvidence(): void
    {
        $counterexample = $this->entry('disproven');
        $wrongSigner = [...$counterexample, 'signer' => [...self::SIGNER, 'repository' => 'owner/other']];
        $this->assertReport(entries: [$wrongSigner, $counterexample], code: 1, verdict: 'rejected', invalid: 1, rejected: ['I1']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function addsContextProvenanceIntegrityAndReplayFailuresWithoutAdmitting(): void
    {
        $valid = $this->entry();
        $otherRun = $valid;
        $otherRun['expected']['execution']['runId'] = 'run-2';
        $otherVerifier = $valid;
        $otherVerifier['expected']['verifier']['id'] = 'unlisted';
        $wrongSubject = $this->entry(attestedDigest: hash('sha256', 'other'));
        $badArtifact = [...$valid, 'artifacts' => ['result' => 'changed']];
        $this->assertReport(
            entries: [$valid, $otherRun, $otherVerifier, $wrongSubject, $badArtifact, $valid],
            code: 2,
            verdict: 'inconclusive',
            invalid: 5,
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function refusesChangedBytesEvenIfTheVerifierWouldAcceptTheOriginalDigest(): void
    {
        $entry = $this->entry();
        file_put_contents($entry['attestation']->path, ' ', FILE_APPEND);
        $this->assertReport(entries: [$entry], code: 2, verdict: 'inconclusive', invalid: 1, incomplete: ['I1']);
        self::assertFileDoesNotExist($this->directory . '/calls');
    }

    #[Test]
    #[Group('fail-closed')]
    public function verifiesAnEightMiBObservationButNeverStartsTheToolForAnExtraByte(): void
    {
        $tooLarge = $this->entry(size: 8_388_609);
        $this->assertReport(entries: [$tooLarge], code: 2, verdict: 'inconclusive', invalid: 1, incomplete: ['I1']);
        self::assertFileDoesNotExist($this->directory . '/calls');

        $this->assertReport(entries: [$this->entry(size: 8_388_608)], code: 0, verdict: 'admitted');
        self::assertFileExists($this->directory . '/calls');
    }

    #[Test]
    #[Group('fail-closed')]
    public function registeredVerifierCannotApproveAnotherRequirement(): void
    {
        $this->assertReport(
            entries: [$this->entry(requirement: 'I2')],
            code: 2,
            verdict: 'inconclusive',
            invalid: 1,
            incomplete: ['I2'],
            requirement: 'I2',
        );
        self::assertFileDoesNotExist($this->directory . '/calls');

        $this->assertReport(
            entries: [$this->entry(requirement: 'I2', verifier: 'other')],
            code: 0,
            verdict: 'admitted',
            requirement: 'I2',
        );
    }

    /** @return array{attestation: ArtifactAttestation, signer: array<string, string>, expected: array<string, mixed>, artifacts: array<string, string>} */
    private function entry(string $state = 'observed', ?string $attestedDigest = null, int $size = 0, string $requirement = 'I1', string $verifier = 'check'): array
    {
        $expected = [
            'requirementId' => $requirement,
            'subject' => [
                'repository' => 'owner/repo',
                'revision' => str_repeat('a', 40),
                'catalogSha256' => hash('sha256', self::CATALOG),
                'lockSha256' => hash('sha256', 'lock'),
            ],
            'verifier' => ['id' => $verifier, 'sha256' => hash('sha256', 'verifier')],
            'execution' => ['runId' => 'run-1', 'outcome' => 'completed', 'environmentSha256' => hash('sha256', 'environment')],
        ];
        $bytes = json_encode([
            ...$expected,
            'schemaVersion' => '0.1',
            'observation' => $state,
            'artifacts' => [['name' => 'result', 'sha256' => hash('sha256', 'sample')]],
        ], JSON_THROW_ON_ERROR);
        $bytes = str_pad($bytes, $size);
        $path = $this->directory . '/' . bin2hex(random_bytes(8)) . '.json';
        file_put_contents($path, $bytes);
        $digest = hash('sha256', $bytes);

        return [
            'attestation' => new ArtifactAttestation(path: $path, sha256: $digest, bundle: $this->verificationResult($attestedDigest ?? $digest)),
            'signer' => self::SIGNER,
            'expected' => $expected,
            'artifacts' => ['result' => 'sample'],
        ];
    }

    private function verificationResult(string $digest): string
    {
        $repository = 'https://github.com/' . self::SIGNER['repository'];

        return json_encode([['verificationResult' => [
            'signature' => ['certificate' => [
                'issuer' => 'https://token.actions.githubusercontent.com',
                'sourceRepositoryURI' => $repository,
                'sourceRepositoryDigest' => self::SIGNER['revision'],
                'sourceRepositoryRef' => self::SIGNER['ref'],
                'subjectAlternativeName' => $repository . '/' . self::SIGNER['workflow'] . '@' . self::SIGNER['ref'],
                'buildSignerDigest' => self::SIGNER['revision'],
                'runnerEnvironment' => 'github-hosted',
            ]],
            'statement' => [
                'predicateType' => 'https://slsa.dev/provenance/v1',
                'subject' => [['digest' => ['sha256' => $digest]]],
            ],
        ]]], JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @param list<string> $rejected
     * @param list<string> $incomplete
     */
    private function assertReport(array $entries, int $code, string $verdict, int $invalid = 0, array $rejected = [], array $incomplete = [], string $requirement = 'I1'): void
    {
        $policy = json_encode([
            'schemaVersion' => '0.2',
            'specification' => '4.8.1',
            'arfa' => '1.3',
            'catalogSha256' => hash('sha256', self::CATALOG),
            'required' => [$requirement => true],
            'verifiers' => ['check' => hash('sha256', 'verifier'), 'other' => hash('sha256', 'verifier')],
            'requirementVerifiers' => [$requirement => 'I1' === $requirement ? 'check' : 'other'],
        ], JSON_THROW_ON_ERROR);
        $tool = $this->directory . '/gh';
        $report = new AttestedAdmissionReport()->execute(
            inputs: ['policyBytes' => $policy, 'policyDigest' => hash('sha256', $policy), 'catalogBytes' => self::CATALOG],
            entries: $entries,
            verifier: ['path' => $tool, 'digest' => hash_file('sha256', $tool)],
            context: new TrustedExecutionContext(
                repository: 'owner/repo',
                revision: str_repeat('a', 40),
                lockSha256: hash('sha256', 'lock'),
                environmentSha256: hash('sha256', 'environment'),
                runId: 'run-1',
                signer: self::SIGNER,
            ),
        );

        self::assertSame($code, $report['exitCode'], $report['json']);
        self::assertSame([
            'schemaVersion' => '0.1',
            'scope' => 'experimental-architecture-admission',
            'policySha256' => hash('sha256', $policy),
            'catalogSha256' => hash('sha256', self::CATALOG),
            'exitCode' => $code,
            'verdict' => $verdict,
            'rejected' => $rejected,
            'incomplete' => $incomplete,
            'invalidEvidence' => $invalid,
        ], json_decode($report['json'], associative: true, flags: JSON_THROW_ON_ERROR));
    }
}
