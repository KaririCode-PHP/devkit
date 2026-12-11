<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\Decoded;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(Decoded::class)]
final class DecodedTest extends TestCase
{
    #[Test]
    public function readsAScalarOfItsTypeAndNothingElse(): void
    {
        $this->assertSame('text', Decoded::string('text'));
        $this->assertNull(Decoded::string(7));
        $this->assertSame(7, Decoded::int(7));
        $this->assertNull(Decoded::int('7'));
        $this->assertFalse(Decoded::bool(false));
        $this->assertNull(Decoded::bool(0));
    }

    #[Test]
    public function readsAnObjectOrAnArrayOfItsKind(): void
    {
        $object = new stdClass();

        $this->assertSame($object, Decoded::object($object));
        $this->assertNull(Decoded::object(['a' => 1]));
        $this->assertSame(['a' => 1], Decoded::array(['a' => 1]));
        $this->assertNull(Decoded::array($object));
    }

    #[Test]
    public function keepsTheArraysAndTheStringsOfAnArrayInTheirOrder(): void
    {
        $this->assertSame([['a'], []], Decoded::arrays([['a'], 'b', 3, []]));
        $this->assertSame(['b', 'c'], Decoded::strings(['x' => 'b', 1, 'c', null]));
        $this->assertSame([], Decoded::arrays('not an array'));
        $this->assertSame([], Decoded::strings(null));
    }

    #[Test]
    public function readsAMapOnlyWhenEveryKeyIsAString(): void
    {
        $this->assertSame(['a' => 1, 'b' => [2]], Decoded::map(['a' => 1, 'b' => [2]]));
        $this->assertSame([], Decoded::map([]));
        $this->assertNull(Decoded::map(['a' => 1, 0 => 2]));
        $this->assertNull(Decoded::map(['list']));
        $this->assertNull(Decoded::map('a=1'));
    }

    #[Test]
    public function readsAListOfStringsOnlyWhenItHoldsNothingElse(): void
    {
        $this->assertSame(['src', 'lib'], Decoded::stringList(['src', 'lib']));
        $this->assertSame([], Decoded::stringList([]));
        $this->assertNull(Decoded::stringList(['src', 1]));
        $this->assertNull(Decoded::stringList(['a' => 'src']));
        $this->assertNull(Decoded::stringList('src'));
    }

    #[Test]
    public function readsStringsByNameOnlyWhenEveryKeyAndValueIsAString(): void
    {
        $this->assertSame(['Unit' => 'tests/Unit'], Decoded::stringMap(['Unit' => 'tests/Unit']));
        $this->assertSame([], Decoded::stringMap([]));
        $this->assertNull(Decoded::stringMap(['Unit' => 1]));
        $this->assertNull(Decoded::stringMap(['tests/Unit']));
        $this->assertNull(Decoded::stringMap(null));
    }
}
