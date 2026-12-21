<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\AdmissionEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AdmissionEvaluator::class)]
#[Group('fail-closed')]
final class AdmissionEvaluatorTest extends TestCase
{
    #[Test]
    public function admitsOnlyCompletePermittedObservations(): void
    {
        $engine = new AdmissionEvaluator();
        self::assertSame('admitted', $engine->evaluate(['I1' => true], ['I1' => 'observed'])['verdict']);
    }

    #[Test]
    public function incompleteAssessmentsNeverPass(): void
    {
        $engine = new AdmissionEvaluator();
        foreach ([
            [[], []],
            [['I1' => true], []],
            [['I1' => false], ['I1' => 'observed']],
            [['I1' => true], ['I1' => 'unknown']],
            [['I1' => true], ['I1' => 'unsupported']],
            [['I1' => true], ['I1' => 'observed', 'I2' => 'observed']],
        ] as [$required, $observations]) {
            self::assertSame('inconclusive', $engine->evaluate($required, $observations)['verdict']);
        }
    }

    #[Test]
    public function counterexampleRejectsEvenWithMissingEvidence(): void
    {
        $result = new AdmissionEvaluator()->evaluate(['I1' => true, 'I2' => true], ['I1' => 'disproven']);
        self::assertSame(['verdict' => 'rejected', 'rejected' => ['I1'], 'incomplete' => ['I2']], $result);
    }
}
