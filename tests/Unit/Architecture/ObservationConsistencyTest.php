<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\ObservationConsistency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObservationConsistency::class)]
final class ObservationConsistencyTest extends TestCase
{
    public function testCounterexampleDominatesInBothOrders(): void
    {
        $entries = [
            ['requirementId' => 'I1', 'observation' => 'observed'],
            ['requirementId' => 'I1', 'observation' => 'disproven'],
        ];
        $engine = new ObservationConsistency();
        self::assertSame(['I1' => 'disproven'], $engine->summarize($entries));
        self::assertSame(['I1' => 'disproven'], $engine->summarize(array_reverse($entries)));
    }

    public function testUnknownCannotBecomeObserved(): void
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
