<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\AdmissionDecision;
use KaririCode\Devkit\Architecture\AdmissionVerdict;
use KaririCode\Devkit\Architecture\AttestedAssessment;
use KaririCode\Devkit\Architecture\AttestedObservation;
use KaririCode\Devkit\Architecture\ObservationContext;
use KaririCode\Devkit\Architecture\ObservationExecution;
use KaririCode\Devkit\Architecture\ObservationSubject;
use KaririCode\Devkit\Architecture\ObservationVerifier;
use KaririCode\Devkit\Architecture\PinnedVerifier;
use KaririCode\Devkit\Architecture\VerifierOutcome;
use KaririCode\Devkit\Security\ArtifactAttestation;
use KaririCode\Devkit\Security\ExpectedBuild;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttestedAssessment::class)]
#[CoversClass(AttestedObservation::class)]
#[Group('fail-closed')]
final class AttestedAssessmentTest extends TestCase
{
    #[Test]
    public function missingArtifactIsInconclusive(): void
    {
        $digest = Sha256::from(str_repeat('a', 64));
        $revision = GitRevision::from(str_repeat('a', 40));
        $entry = new AttestedObservation(
            attestation: new ArtifactAttestation(path: '/nonexistent/observation.json', sha256: $digest->digits, bundle: '{}'),
            signer: new ExpectedBuild(repository: 'owner/repo', revision: $revision->digits, ref: 'refs/heads/main', workflow: '.github/workflows/assessment.yml'),
            expected: new ObservationContext(
                'I1',
                new ObservationSubject('owner/repo', $revision, $digest, $digest),
                new ObservationVerifier('fixture', $digest),
                new ObservationExecution('run-1', VerifierOutcome::Completed, $digest),
            ),
            artifacts: [],
        );
        $result = new AttestedAssessment()->evaluate(required: ['I1' => true, 'I2' => true], entries: [$entry, $entry], verifier: new PinnedVerifier('/nonexistent/kcode-gh', $digest));
        self::assertEquals(new AdmissionDecision(AdmissionVerdict::Inconclusive, rejected: [], incomplete: ['I1', 'I2'], invalidEvidence: 2), $result);
    }
}
