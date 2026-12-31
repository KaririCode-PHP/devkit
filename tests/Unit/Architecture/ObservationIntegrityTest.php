<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\Observation;
use KaririCode\Devkit\Architecture\ObservationContext;
use KaririCode\Devkit\Architecture\ObservationExecution;
use KaririCode\Devkit\Architecture\ObservationIntegrity;
use KaririCode\Devkit\Architecture\ObservationMismatch;
use KaririCode\Devkit\Architecture\ObservationState;
use KaririCode\Devkit\Architecture\ObservationSubject;
use KaririCode\Devkit\Architecture\ObservationVerifier;
use KaririCode\Devkit\Architecture\ObservedArtifact;
use KaririCode\Devkit\Architecture\VerifierOutcome;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObservationIntegrity::class)]
#[CoversClass(ObservationMismatch::class)]
#[CoversClass(ObservationSubject::class)]
#[CoversClass(ObservationVerifier::class)]
#[CoversClass(ObservationExecution::class)]
#[Group('fail-closed')]
final class ObservationIntegrityTest extends TestCase
{
    /** @return iterable<string, array{ObservationMismatch, ObservationContext}> */
    public static function otherContexts(): iterable
    {
        $expected = self::context();
        yield 'requirement' => [ObservationMismatch::Requirement, new ObservationContext('other', $expected->subject, $expected->verifier, $expected->execution)];
        yield 'repository' => [ObservationMismatch::Subject, self::about(self::subject('other', '1', '2', '3'))];
        yield 'revision' => [ObservationMismatch::Subject, self::about(self::subject('owner/repo', '9', '2', '3'))];
        yield 'catalog' => [ObservationMismatch::Subject, self::about(self::subject('owner/repo', '1', '9', '3'))];
        yield 'lock' => [ObservationMismatch::Subject, self::about(self::subject('owner/repo', '1', '2', '9'))];
        yield 'verifier' => [ObservationMismatch::Verifier, self::by(new ObservationVerifier('other', self::digest('4')))];
        yield 'code of the verifier' => [ObservationMismatch::Verifier, self::by(new ObservationVerifier('fixture', self::digest('9')))];
        yield 'run' => [ObservationMismatch::Execution, self::during(new ObservationExecution('other', VerifierOutcome::Completed, self::digest('5')))];
        yield 'outcome' => [ObservationMismatch::Execution, self::during(new ObservationExecution('1e3', VerifierOutcome::Timeout, self::digest('5')))];
        yield 'environment' => [ObservationMismatch::Execution, self::during(new ObservationExecution('1e3', VerifierOutcome::Completed, self::digest('9')))];
        yield 'seed' => [ObservationMismatch::Execution, self::during(new ObservationExecution('1e3', VerifierOutcome::Completed, self::digest('5'), ''))];
        yield 'run of the same numeric value' => [ObservationMismatch::Execution, self::during(new ObservationExecution('1000', VerifierOutcome::Completed, self::digest('5')))];
    }

    #[DataProvider('otherContexts')]
    #[Test]
    public function bindsEveryFieldOfTheContext(ObservationMismatch $mismatch, ObservationContext $other): void
    {
        self::assertSame([$mismatch], $this->differences($other));
    }

    #[Test]
    public function acceptsTheExpectedContextWhenItIsAnotherCopy(): void
    {
        self::assertSame([], $this->differences(self::context()));
    }

    #[Test]
    public function namesEveryFieldThatDiffers(): void
    {
        $other = new ObservationContext(
            'other',
            self::subject('other', '9', '9', '9'),
            new ObservationVerifier('other', self::digest('9')),
            new ObservationExecution('other', VerifierOutcome::Error, self::digest('9')),
        );

        self::assertSame(
            [ObservationMismatch::Requirement, ObservationMismatch::Subject, ObservationMismatch::Verifier, ObservationMismatch::Execution],
            $this->differences($other),
        );
    }

    #[Test]
    public function rejectsChangedBytesAndMissingArtifacts(): void
    {
        foreach ([[], ['result' => 'tampered']] as $artifacts) {
            self::assertSame([ObservationMismatch::ArtifactBytes], new ObservationIntegrity()->verify(observation: $this->observation(self::context()), expected: self::context(), artifacts: $artifacts));
        }
    }

    #[Test]
    public function rejectsDuplicateAndUnexpectedArtifacts(): void
    {
        $entry = new ObservedArtifact('result', Sha256::of('sample'));
        $observation = new Observation(self::context(), ObservationState::Observed, [$entry, $entry, new ObservedArtifact('lost', Sha256::of('missing'))]);
        $errors = new ObservationIntegrity()->verify(observation: $observation, expected: self::context(), artifacts: ['result' => 'sample', 'extra' => 'extra']);
        self::assertSame([ObservationMismatch::DuplicateArtifact, ObservationMismatch::ArtifactBytes, ObservationMismatch::UnexpectedArtifact], $errors);
    }

    /** @return list<ObservationMismatch> What the integrity check says about an observation made in this context */
    private function differences(ObservationContext $observed): array
    {
        return new ObservationIntegrity()->verify(observation: $this->observation($observed), expected: self::context(), artifacts: ['result' => 'sample']);
    }

    private function observation(ObservationContext $context): Observation
    {
        return new Observation($context, ObservationState::Observed, [new ObservedArtifact('result', Sha256::of('sample'))]);
    }

    private static function about(ObservationSubject $subject): ObservationContext
    {
        $context = self::context();

        return new ObservationContext($context->requirementId, $subject, $context->verifier, $context->execution);
    }

    private static function by(ObservationVerifier $verifier): ObservationContext
    {
        $context = self::context();

        return new ObservationContext($context->requirementId, $context->subject, $verifier, $context->execution);
    }

    private static function during(ObservationExecution $execution): ObservationContext
    {
        $context = self::context();

        return new ObservationContext($context->requirementId, $context->subject, $context->verifier, $execution);
    }

    private static function context(): ObservationContext
    {
        return new ObservationContext(
            'ARFA-1.3-I1',
            self::subject('owner/repo', '1', '2', '3'),
            new ObservationVerifier('fixture', self::digest('4')),
            new ObservationExecution('1e3', VerifierOutcome::Completed, self::digest('5')),
        );
    }

    /** A subject whose revision and digests repeat one digit each. */
    private static function subject(string $repository, string $revision, string $catalog, string $lock): ObservationSubject
    {
        return new ObservationSubject($repository, GitRevision::from(str_repeat($revision, 40)), self::digest($catalog), self::digest($lock));
    }

    private static function digest(string $digit): Sha256
    {
        return Sha256::from(str_repeat($digit, 64));
    }
}
