<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\CoverageMinimum;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CoverageMinimum::class)]
final class CoverageMinimumTest extends TestCase
{
    #[Test]
    public function isReadFromTheOptionOfZeroToOneHundredPercent(): void
    {
        foreach (['--min=0' => 0, '--min=9' => 9, '--min=80' => 80, '--min=100' => 100] as $argument => $percent) {
            $this->assertSame($percent, CoverageMinimum::ofOption($argument)?->percent, $argument);
        }
        foreach (['', '80', '--min', '--min=', '--min=101', '--min=080', '--min=-1', '--min=8.5', "--min=80\n", ' --min=80', '--minimum=80'] as $argument) {
            $this->assertNotInstanceOf(CoverageMinimum::class, CoverageMinimum::ofOption($argument), $argument);
        }
    }

    #[Test]
    public function isMissedBelowTheShareAndNotAtIt(): void
    {
        $minimum = CoverageMinimum::ofOption('--min=80');

        $this->assertInstanceOf(CoverageMinimum::class, $minimum);
        $this->assertFalse($minimum->isMissedBy(4, 5));
        $this->assertTrue($minimum->isMissedBy(3, 4));
        $this->assertTrue($minimum->isMissedBy(799, 1000));
    }
}
