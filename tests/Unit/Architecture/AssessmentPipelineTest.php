<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\AdmissionDecision;
use KaririCode\Devkit\Architecture\AdmissionVerdict;
use KaririCode\Devkit\Architecture\AssessmentPipeline;
use KaririCode\Devkit\Architecture\DeliveredObservation;
use KaririCode\Devkit\Architecture\ObservationContext;
use KaririCode\Devkit\Architecture\ObservationExecution;
use KaririCode\Devkit\Architecture\ObservationSubject;
use KaririCode\Devkit\Architecture\ObservationVerifier;
use KaririCode\Devkit\Architecture\VerifierOutcome;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AssessmentPipeline::class)]
#[CoversClass(DeliveredObservation::class)]
#[Group('fail-closed')]
final class AssessmentPipelineTest extends TestCase
{
    #[Test]
    public function repeatedAssessmentsKeepDecisionsAndRunHistoryLocalToEachCall(): void
    {
        $pipeline = new AssessmentPipeline();
        $required = ['I1' => true];
        $entry = $this->entry('I1', 'run-1');

        $first = $pipeline->evaluate($required, [$entry]);
        $replayed = $pipeline->evaluate($required, [$entry, $entry]);
        $empty = $pipeline->evaluate($required, []);
        $last = $pipeline->evaluate($required, [$entry]);

        self::assertEquals(new AdmissionDecision(AdmissionVerdict::Admitted, [], []), $first);
        self::assertSame(AdmissionVerdict::Inconclusive, $replayed->verdict);
        self::assertSame(1, $replayed->invalidEvidence);
        self::assertEquals(new AdmissionDecision(AdmissionVerdict::Inconclusive, [], ['I1']), $empty);
        self::assertEquals($first, $last);
        self::assertNotSame($first, $last);
    }

    #[Test]
    public function rejectsAValidDocumentBeyondTheByteLimitOrWithAnUnrelatedPin(): void
    {
        $pipeline = new AssessmentPipeline();
        $entry = $this->entry('I1', 'run-1');
        $bytes = str_pad($entry->bytes, 8_388_608);
        self::assertSame(AdmissionVerdict::Admitted, $pipeline->evaluate(['I1' => true], [$this->delivered($entry, $bytes)])->verdict);
        $large = $this->delivered($entry, $bytes . ' ');
        $wrongPin = new DeliveredObservation($entry->bytes, Sha256::of('other'), $entry->expected, $entry->artifacts);
        foreach ([$large, $wrongPin] as $invalid) {
            $result = $pipeline->evaluate(['I1' => true], [$invalid]);
            self::assertSame(['I1'], $result->incomplete);
            self::assertSame(1, $result->invalidEvidence);
        }
    }

    #[Test]
    public function countsPinnedButInvalidDocumentsWithoutHidingARejection(): void
    {
        $entry = $this->entry('I1', 'run-1', state: 'disproven');
        $batch = [$entry];
        foreach (['{', 'null', '{}', str_repeat(' ', 8_388_609)] as $bytes) {
            $batch[] = $this->delivered($entry, $bytes);
        }

        self::assertEquals(
            new AdmissionDecision(AdmissionVerdict::Rejected, rejected: ['I1'], incomplete: [], invalidEvidence: 4),
            new AssessmentPipeline()->evaluate(['I1' => true], $batch),
        );
    }

    #[Test]
    public function validEvidenceAndTamperedBytes(): void
    {
        $entry = $this->entry('I1', 'run-1');
        $pipeline = new AssessmentPipeline();
        self::assertSame(AdmissionVerdict::Admitted, $pipeline->evaluate(['I1' => true], [$entry])->verdict);
        $tampered = new DeliveredObservation($entry->bytes . ' ', $entry->trustedDigest, $entry->expected, $entry->artifacts);
        self::assertSame(AdmissionVerdict::Inconclusive, $pipeline->evaluate(['I1' => true], [$entry, $tampered])->verdict);
        $withoutArtifacts = new DeliveredObservation($entry->bytes, $entry->trustedDigest, $entry->expected, []);
        self::assertSame(AdmissionVerdict::Inconclusive, $pipeline->evaluate(['I1' => true], [$withoutArtifacts])->verdict);
    }

    #[Test]
    public function batchRequiresEveryObligationAndAllowsIndependentRuns(): void
    {
        $pipeline = new AssessmentPipeline();
        $required = ['I1' => true, 'I2' => true];
        $first = $this->entry('I1', 'run-1', reverseSubject: true);
        $second = $this->entry('I2', 'run-1');
        $independent = $this->entry('I1', 'run-2');

        self::assertSame(['I2'], $pipeline->evaluate($required, [$first])->incomplete);
        self::assertEquals(
            new AdmissionDecision(AdmissionVerdict::Admitted, rejected: [], incomplete: []),
            $pipeline->evaluate($required, [$first, $second, $independent]),
        );
    }

    #[Test]
    public function replayedRunCannotAdmitOrMaskCounterexample(): void
    {
        $pipeline = new AssessmentPipeline();
        $passing = $this->entry('I1', 'run-1');
        $counterexample = $this->entry('I1', 'run-1', state: 'disproven');

        $duplicate = $pipeline->evaluate(['I1' => true], [$passing, $passing]);
        self::assertSame(AdmissionVerdict::Inconclusive, $duplicate->verdict);
        self::assertSame(1, $duplicate->invalidEvidence);
        foreach ([[$passing, $counterexample], [$counterexample, $passing]] as $batch) {
            $result = $pipeline->evaluate(['I1' => true], $batch);
            self::assertSame(AdmissionVerdict::Rejected, $result->verdict);
            self::assertSame(['I1'], $result->rejected);
            self::assertSame(1, $result->invalidEvidence);
        }
    }

    /** The same entry with other bytes and the digest of those. */
    private function delivered(DeliveredObservation $entry, string $bytes): DeliveredObservation
    {
        return new DeliveredObservation($bytes, Sha256::of($bytes), $entry->expected, $entry->artifacts);
    }

    private function entry(string $requirement, string $runId, string $state = 'observed', bool $reverseSubject = false): DeliveredObservation
    {
        $digest = Sha256::from(str_repeat('a', 64));
        $revision = GitRevision::from(str_repeat('a', 40));
        $subject = ['repository' => 'owner/repo', 'revision' => $revision->digits, 'catalogSha256' => $digest->digits, 'lockSha256' => $digest->digits];
        $bytes = json_encode([
            'requirementId' => $requirement,
            'subject' => $reverseSubject ? array_reverse($subject, true) : $subject,
            'verifier' => ['id' => 'fixture', 'sha256' => $digest->digits],
            'execution' => ['runId' => $runId, 'outcome' => 'completed', 'environmentSha256' => $digest->digits],
            'schemaVersion' => '0.1',
            'observation' => $state,
            'artifacts' => [['name' => 'result', 'sha256' => hash('sha256', 'sample')]],
        ], JSON_THROW_ON_ERROR);
        $expected = new ObservationContext(
            $requirement,
            new ObservationSubject('owner/repo', $revision, $digest, $digest),
            new ObservationVerifier('fixture', $digest),
            new ObservationExecution($runId, VerifierOutcome::Completed, $digest),
        );

        return new DeliveredObservation($bytes, Sha256::of($bytes), $expected, ['result' => 'sample']);
    }
}
