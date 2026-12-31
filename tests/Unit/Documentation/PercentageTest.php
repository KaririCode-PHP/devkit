<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\Percentage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Percentage::class)]
final class PercentageTest extends TestCase
{
    #[Test]
    public function isTheShareOfThePartRoundedToTwoPlaces(): void
    {
        $this->assertSame(0.0, Percentage::of(0, 7)?->value);
        $this->assertSame(33.33, Percentage::of(1, 3)?->value);
        $this->assertSame(66.67, Percentage::of(2, 3)?->value);
        $this->assertSame(50.0, Percentage::of(1, 2)?->value);
        $this->assertSame(100.0, Percentage::of(7, 7)?->value);
    }

    #[Test]
    public function isNothingWithoutAWhole(): void
    {
        $this->assertNotInstanceOf(Percentage::class, Percentage::of(0, 0));
    }
}
