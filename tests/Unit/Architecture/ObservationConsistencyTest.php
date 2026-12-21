<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\ObservationConsistency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObservationConsistency::class)]
#[Group('fail-closed')]
final class ObservationConsistencyTest extends TestCase
{
    #[Test]
    public function retainsIndependentRequirementsAndConsistentRepeatedResults(): void
    {
        $entries = [
            ['requirementId' => 'I1', 'observation' => 'observed'],
            ['requirementId' => 'I2', 'observation' => 'unsupported'],
        ];
        self::assertSame(['I1' => 'observed', 'I2' => 'unsupported'], new ObservationConsistency()->summarize([...$entries, ...$entries]));
    }

    #[Test]
    public function conflictingSupportIsUnknownInEitherOrder(): void
    {
        $engine = new ObservationConsistency();
        $entries = [
            ['requirementId' => 'I1', 'observation' => 'observed'],
            ['requirementId' => 'I1', 'observation' => 'unsupported'],
        ];

        self::assertSame(['I1' => 'unknown'], $engine->summarize($entries));
        self::assertSame(['I1' => 'unknown'], $engine->summarize(array_reverse($entries)));
    }

    #[Test]
    public function counterexampleDominatesInBothOrders(): void
    {
        $entries = [
            ['requirementId' => 'I1', 'observation' => 'observed'],
            ['requirementId' => 'I1', 'observation' => 'disproven'],
        ];
        $engine = new ObservationConsistency();
        self::assertSame(['I1' => 'disproven'], $engine->summarize($entries));
        self::assertSame(['I1' => 'disproven'], $engine->summarize(array_reverse($entries)));
    }

    #[Test]
    public function unknownCannotBecomeObserved(): void
    {
        $entries = [
            ['requirementId' => 'I1', 'observation' => 'unknown'],
            ['requirementId' => 'I1', 'observation' => 'observed'],
        ];
        $engine = new ObservationConsistency();
        self::assertSame(['I1' => 'unknown'], $engine->summarize($entries));
        self::assertSame(['I1' => 'unknown'], $engine->summarize(array_reverse($entries)));
    }
}
