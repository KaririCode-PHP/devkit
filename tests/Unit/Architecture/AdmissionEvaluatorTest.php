<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\AdmissionEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AdmissionEvaluator::class)]
final class AdmissionEvaluatorTest extends TestCase
{
    public function testAdmitsOnlyCompletePermittedObservations(): void
    {
        $engine = new AdmissionEvaluator();
        self::assertSame('admitted', $engine->evaluate(['I1' => true], ['I1' => 'observed'])['verdict']);
    }

    public function testIncompleteAssessmentsNeverPass(): void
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

    public function testCounterexampleRejectsEvenWithMissingEvidence(): void
    {
        $result = new AdmissionEvaluator()->evaluate(['I1' => true, 'I2' => true], ['I1' => 'disproven']);
        self::assertSame(['verdict' => 'rejected', 'rejected' => ['I1'], 'incomplete' => ['I2']], $result);
    }
}
