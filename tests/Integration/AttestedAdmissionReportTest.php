<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Architecture\AdmissionEvaluator;
use KaririCode\Devkit\Architecture\AdmissionReport;
use KaririCode\Devkit\Architecture\AdmissionReportRecord;
use KaririCode\Devkit\Architecture\AssessmentPipeline;
use KaririCode\Devkit\Architecture\AttestedAdmissionReport;
use KaririCode\Devkit\Architecture\AttestedAssessment;
use KaririCode\Devkit\Architecture\AttestedObservation;
use KaririCode\Devkit\Architecture\ExecutableAdmissionGate;
use KaririCode\Devkit\Architecture\ObservationContext;
use KaririCode\Devkit\Architecture\ObservationExecution;
use KaririCode\Devkit\Architecture\ObservationProvenance;
use KaririCode\Devkit\Architecture\ObservationSubject;
use KaririCode\Devkit\Architecture\ObservationVerifier;
use KaririCode\Devkit\Architecture\PinnedPlan;
use KaririCode\Devkit\Architecture\PinnedVerifier;
use KaririCode\Devkit\Architecture\TrustedExecutionContext;
use KaririCode\Devkit\Architecture\VerifierOutcome;
use KaririCode\Devkit\Security\ArtifactAttestation;
use KaririCode\Devkit\Security\ExpectedBuild;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Exercise the complete report path with a stand-in for the two GitHub CLI operations. */
#[CoversClass(AttestedAdmissionReport::class)]
#[CoversClass(AdmissionReport::class)]
#[CoversClass(AdmissionReportRecord::class)]
#[CoversClass(ExecutableAdmissionGate::class)]
#[CoversClass(AttestedAssessment::class)]
#[CoversClass(ObservationProvenance::class)]
#[CoversClass(AssessmentPipeline::class)]
#[CoversClass(AdmissionEvaluator::class)]
#[CoversClass(ExpectedBuild::class)]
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
        $entry = $this->expecting($this->entry(), runId: 'run-2');
        $this->assertReport(entries: [$entry], code: 2, verdict: 'inconclusive', invalid: 1, incomplete: ['I1']);
        self::assertFileDoesNotExist($this->directory . '/calls');
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEmptyPinAdmitsNothingEvenWhenTheObservationRepeatsIt(): void
    {
        foreach ([['repository' => ''], ['runId' => '']] as $empty) {
            $this->assertReport(...$empty, entries: [$this->entry(...$empty)], code: 2, verdict: 'inconclusive', invalid: 1, incomplete: ['I1']);
        }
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
        $wrongSigner = new AttestedObservation($counterexample->attestation, self::signer('owner/other'), $counterexample->expected, $counterexample->artifacts);
        $this->assertReport(entries: [$wrongSigner, $counterexample], code: 1, verdict: 'rejected', invalid: 1, rejected: ['I1']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function addsContextProvenanceIntegrityAndReplayFailuresWithoutAdmitting(): void
    {
        $valid = $this->entry();
        $otherRun = $this->expecting($valid, runId: 'run-2');
        $otherVerifier = $this->expecting($valid, verifier: 'unlisted');
        $wrongSubject = $this->entry(attestedDigest: hash('sha256', 'other'));
        $badArtifact = new AttestedObservation($valid->attestation, $valid->signer, $valid->expected, ['result' => 'changed']);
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
        file_put_contents($entry->attestation->path, ' ', FILE_APPEND);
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

    /** The same observation, handed over as one of another run or verifier. */
    private function expecting(AttestedObservation $entry, ?string $runId = null, ?string $verifier = null): AttestedObservation
    {
        $expected = $entry->expected;

        return new AttestedObservation($entry->attestation, $entry->signer, new ObservationContext(
            $expected->requirementId,
            $expected->subject,
            new ObservationVerifier($verifier ?? $expected->verifier->id, $expected->verifier->sha256),
            new ObservationExecution($runId ?? $expected->execution->runId, $expected->execution->outcome, $expected->execution->environmentSha256),
        ), $entry->artifacts);
    }

    private static function signer(string $repository = self::SIGNER['repository']): ExpectedBuild
    {
        return new ExpectedBuild($repository, GitRevision::from(self::SIGNER['revision']), self::SIGNER['ref'], self::SIGNER['workflow']);
    }

    private function entry(string $state = 'observed', ?string $attestedDigest = null, int $size = 0, string $requirement = 'I1', string $verifier = 'check', string $repository = 'owner/repo', string $runId = 'run-1'): AttestedObservation
    {
        $bytes = json_encode([
            'requirementId' => $requirement,
            'subject' => [
                'repository' => $repository,
                'revision' => str_repeat('a', 40),
                'catalogSha256' => hash('sha256', self::CATALOG),
                'lockSha256' => hash('sha256', 'lock'),
            ],
            'verifier' => ['id' => $verifier, 'sha256' => hash('sha256', 'verifier')],
            'execution' => ['runId' => $runId, 'outcome' => 'completed', 'environmentSha256' => hash('sha256', 'environment')],
            'schemaVersion' => '0.1',
            'observation' => $state,
            'artifacts' => [['name' => 'result', 'sha256' => hash('sha256', 'sample')]],
        ], JSON_THROW_ON_ERROR);
        $bytes = str_pad($bytes, $size);
        $path = $this->directory . '/' . bin2hex(random_bytes(8)) . '.json';
        file_put_contents($path, $bytes);
        $digest = hash('sha256', $bytes);

        return new AttestedObservation(
            attestation: new ArtifactAttestation(path: $path, sha256: Sha256::from($digest), bundle: $this->verificationResult($attestedDigest ?? $digest)),
            signer: self::signer(),
            expected: new ObservationContext(
                $requirement,
                new ObservationSubject($repository, GitRevision::from(str_repeat('a', 40)), Sha256::of(self::CATALOG), Sha256::of('lock')),
                new ObservationVerifier($verifier, Sha256::of('verifier')),
                new ObservationExecution($runId, VerifierOutcome::Completed, Sha256::of('environment')),
            ),
            artifacts: ['result' => 'sample'],
        );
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
     * @param list<AttestedObservation> $entries
     * @param list<string> $rejected
     * @param list<string> $incomplete
     */
    private function assertReport(array $entries, int $code, string $verdict, int $invalid = 0, array $rejected = [], array $incomplete = [], string $requirement = 'I1', string $repository = 'owner/repo', string $runId = 'run-1'): void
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
        $toolDigest = Sha256::ofFile($tool);
        self::assertNotNull($toolDigest);
        $report = new AttestedAdmissionReport()->execute(
            plan: new PinnedPlan($policy, Sha256::of($policy), self::CATALOG),
            entries: $entries,
            verifier: new PinnedVerifier($tool, $toolDigest),
            context: new TrustedExecutionContext(
                repository: $repository,
                revision: GitRevision::from(str_repeat('a', 40)),
                lockSha256: Sha256::of('lock'),
                environmentSha256: Sha256::of('environment'),
                runId: $runId,
                signer: self::signer(),
            ),
        );

        self::assertSame($code, $report->exitCode, $report->json);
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
        ], json_decode($report->json, associative: true, flags: JSON_THROW_ON_ERROR));
    }
}
