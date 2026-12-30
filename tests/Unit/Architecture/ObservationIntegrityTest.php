<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\Observation;
use KaririCode\Devkit\Architecture\ObservationContext;
use KaririCode\Devkit\Architecture\ObservationExecution;
use KaririCode\Devkit\Architecture\ObservationIntegrity;
use KaririCode\Devkit\Architecture\ObservationState;
use KaririCode\Devkit\Architecture\ObservationSubject;
use KaririCode\Devkit\Architecture\ObservationVerifier;
use KaririCode\Devkit\Architecture\ObservedArtifact;
use KaririCode\Devkit\Architecture\VerifierOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObservationIntegrity::class)]
#[Group('fail-closed')]
final class ObservationIntegrityTest extends TestCase
{
    #[Test]
    public function bindsEveryFieldOfTheContext(): void
    {
        $expected = $this->context();
        self::assertSame([], $this->differences($expected));
        foreach ([
            'requirementId' => [new ObservationContext('other', $expected->subject, $expected->verifier, $expected->execution)],
            'subject' => [
                $this->about(new ObservationSubject('other', str_repeat('1', 40), str_repeat('2', 64), str_repeat('3', 64))),
                $this->about(new ObservationSubject('owner/repo', str_repeat('9', 40), str_repeat('2', 64), str_repeat('3', 64))),
                $this->about(new ObservationSubject('owner/repo', str_repeat('1', 40), str_repeat('9', 64), str_repeat('3', 64))),
                $this->about(new ObservationSubject('owner/repo', str_repeat('1', 40), str_repeat('2', 64), str_repeat('9', 64))),
            ],
            'verifier' => [
                $this->by(new ObservationVerifier('other', str_repeat('4', 64))),
                $this->by(new ObservationVerifier('fixture', str_repeat('9', 64))),
            ],
            'execution' => [
                $this->during(new ObservationExecution('other', VerifierOutcome::Completed, str_repeat('5', 64))),
                $this->during(new ObservationExecution('1e3', VerifierOutcome::Timeout, str_repeat('5', 64))),
                $this->during(new ObservationExecution('1e3', VerifierOutcome::Completed, str_repeat('9', 64))),
                $this->during(new ObservationExecution('1e3', VerifierOutcome::Completed, str_repeat('5', 64), '')),
                // Two numeric texts of one value are two run identifiers.
                $this->during(new ObservationExecution('1000', VerifierOutcome::Completed, str_repeat('5', 64))),
            ],
        ] as $field => $others) {
            foreach ($others as $other) {
                self::assertSame(['context-mismatch:' . $field], $this->differences($other));
            }
        }
    }

    #[Test]
    public function namesEveryFieldThatDiffers(): void
    {
        $other = new ObservationContext(
            'other',
            new ObservationSubject('other', '', '', ''),
            new ObservationVerifier('other', ''),
            new ObservationExecution('other', VerifierOutcome::Error, ''),
        );

        self::assertSame(
            ['context-mismatch:requirementId', 'context-mismatch:subject', 'context-mismatch:verifier', 'context-mismatch:execution'],
            $this->differences($other),
        );
    }

    #[Test]
    public function rejectsChangedBytesAndMissingArtifacts(): void
    {
        foreach ([[], ['result' => 'tampered']] as $artifacts) {
            self::assertSame(['artifact-mismatch'], new ObservationIntegrity()->verify(observation: $this->observation($this->context()), expected: $this->context(), artifacts: $artifacts));
        }
    }

    #[Test]
    public function rejectsDuplicateAndUnexpectedArtifacts(): void
    {
        $entry = new ObservedArtifact('result', hash('sha256', 'sample'));
        $observation = new Observation($this->context(), ObservationState::Observed, [$entry, $entry, new ObservedArtifact('lost', hash('sha256', 'missing'))]);
        $errors = new ObservationIntegrity()->verify(observation: $observation, expected: $this->context(), artifacts: ['result' => 'sample', 'extra' => 'extra']);
        self::assertSame(['duplicate-artifact', 'artifact-mismatch', 'unexpected-artifact'], $errors);
    }

    /** @return list<string> What the integrity check says about an observation made in this context */
    private function differences(ObservationContext $observed): array
    {
        return new ObservationIntegrity()->verify(observation: $this->observation($observed), expected: $this->context(), artifacts: ['result' => 'sample']);
    }

    private function observation(ObservationContext $context): Observation
    {
        return new Observation($context, ObservationState::Observed, [new ObservedArtifact('result', hash('sha256', 'sample'))]);
    }

    private function about(ObservationSubject $subject): ObservationContext
    {
        $context = $this->context();

        return new ObservationContext($context->requirementId, $subject, $context->verifier, $context->execution);
    }

    private function by(ObservationVerifier $verifier): ObservationContext
    {
        $context = $this->context();

        return new ObservationContext($context->requirementId, $context->subject, $verifier, $context->execution);
    }

    private function during(ObservationExecution $execution): ObservationContext
    {
        $context = $this->context();

        return new ObservationContext($context->requirementId, $context->subject, $context->verifier, $execution);
    }

    private function context(): ObservationContext
    {
        return new ObservationContext(
            'ARFA-1.3-I1',
            new ObservationSubject('owner/repo', str_repeat('1', 40), str_repeat('2', 64), str_repeat('3', 64)),
            new ObservationVerifier('fixture', str_repeat('4', 64)),
            new ObservationExecution('1e3', VerifierOutcome::Completed, str_repeat('5', 64)),
        );
    }
}
