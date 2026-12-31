<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\AdmissionDecision;
use KaririCode\Devkit\Architecture\AdmissionEvaluator;
use KaririCode\Devkit\Architecture\AdmissionVerdict;
use KaririCode\Devkit\Architecture\ObservationState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AdmissionEvaluator::class)]
#[CoversClass(AdmissionDecision::class)]
#[CoversClass(AdmissionVerdict::class)]
#[Group('fail-closed')]
final class AdmissionEvaluatorTest extends TestCase
{
    #[Test]
    public function admitsOnlyCompletePermittedObservations(): void
    {
        $engine = new AdmissionEvaluator();
        self::assertSame(AdmissionVerdict::Admitted, $engine->evaluate(['I1' => true], ['I1' => ObservationState::Observed])->verdict);
    }

    #[Test]
    public function incompleteAssessmentsNeverPass(): void
    {
        $engine = new AdmissionEvaluator();
        foreach ([
            [[], []],
            [['I1' => true], []],
            [['I1' => false], ['I1' => ObservationState::Observed]],
            [['I1' => true], ['I1' => ObservationState::Unknown]],
            [['I1' => true], ['I1' => ObservationState::Unsupported]],
            [['I1' => true], ['I1' => ObservationState::Observed, 'I2' => ObservationState::Observed]],
        ] as [$required, $observations]) {
            self::assertSame(AdmissionVerdict::Inconclusive, $engine->evaluate($required, $observations)->verdict);
        }
    }

    #[Test]
    public function counterexampleRejectsEvenWithMissingEvidence(): void
    {
        $result = new AdmissionEvaluator()->evaluate(['I1' => true, 'I2' => true], ['I1' => ObservationState::Disproven, 'I3' => ObservationState::Observed]);
        self::assertEquals(new AdmissionDecision(AdmissionVerdict::Rejected, ['I1'], ['I2', 'I3']), $result);
    }

    #[Test]
    public function evidenceHeldBackPreventsAnAdmissionAndNeverHidesACounterexample(): void
    {
        $admitted = new AdmissionDecision(AdmissionVerdict::Admitted, [], []);
        self::assertEquals($admitted, $admitted->withInvalidEvidence(0));
        self::assertEquals(new AdmissionDecision(AdmissionVerdict::Inconclusive, [], [], 3), $admitted->withInvalidEvidence(1)->withInvalidEvidence(2));

        $rejected = new AdmissionDecision(AdmissionVerdict::Rejected, ['I1'], ['I2'], 1);
        self::assertEquals(new AdmissionDecision(AdmissionVerdict::Rejected, ['I1'], ['I2'], 2), $rejected->withInvalidEvidence(1));
    }

    #[Test]
    public function onlyAnAdmissionExitsWithZero(): void
    {
        self::assertSame(
            ['admitted' => 0, 'rejected' => 1, 'inconclusive' => 2],
            array_combine(
                array_column(AdmissionVerdict::cases(), 'value'),
                array_map(static fn(AdmissionVerdict $verdict): int => $verdict->exitCode(), AdmissionVerdict::cases()),
            ),
        );
    }
}
