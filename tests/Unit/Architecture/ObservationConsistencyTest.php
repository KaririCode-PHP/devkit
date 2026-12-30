<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\ObservationConsistency;
use KaririCode\Devkit\Architecture\ObservationState;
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
        self::assertSame(
            ['I1' => ObservationState::Observed, 'I2' => ObservationState::Unsupported],
            new ObservationConsistency()->summarize([
                'I1' => [ObservationState::Observed, ObservationState::Observed],
                'I2' => [ObservationState::Unsupported, ObservationState::Unsupported],
            ]),
        );
    }

    #[Test]
    public function conflictingSupportIsUnknownInEitherOrder(): void
    {
        $this->assertSummary(ObservationState::Unknown, [ObservationState::Observed, ObservationState::Unsupported]);
    }

    #[Test]
    public function counterexampleDominatesInBothOrders(): void
    {
        $this->assertSummary(ObservationState::Disproven, [ObservationState::Observed, ObservationState::Disproven]);
        $this->assertSummary(ObservationState::Disproven, [ObservationState::Observed, ObservationState::Unsupported, ObservationState::Disproven]);
    }

    #[Test]
    public function unknownCannotBecomeObserved(): void
    {
        $this->assertSummary(ObservationState::Unknown, [ObservationState::Unknown, ObservationState::Observed]);
        $this->assertSummary(ObservationState::Unknown, [ObservationState::Observed, ObservationState::Unsupported, ObservationState::Observed]);
    }

    /** @param non-empty-list<ObservationState> $states */
    private function assertSummary(ObservationState $expected, array $states): void
    {
        $engine = new ObservationConsistency();
        self::assertSame(['I1' => $expected], $engine->summarize(['I1' => $states]));
        self::assertSame(['I1' => $expected], $engine->summarize(['I1' => array_reverse($states)]));
    }
}
