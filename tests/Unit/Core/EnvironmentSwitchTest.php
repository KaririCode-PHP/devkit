<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\Core\EnvironmentSwitch;
use KaririCode\Devkit\Exception\InvalidDevkitConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(EnvironmentSwitch::class)]
#[CoversClass(InvalidDevkitConfigurationException::class)]
final class EnvironmentSwitchTest extends TestCase
{
    /** @return iterable<string, array{mixed, bool|null}> */
    public static function values(): iterable
    {
        foreach (['1', 'true', 'yes', 'on', ' ON '] as $value) {
            yield "\"{$value}\" is on" => [$value, true];
        }
        foreach (['0', 'false', 'no', 'off', 'False'] as $value) {
            yield "\"{$value}\" is off" => [$value, false];
        }
        yield 'an unset variable is absent' => [false, null];
        yield 'a variable missing from an array is absent' => [null, null];
        yield 'an empty variable is absent' => ['', null];
    }

    #[Test]
    #[DataProvider('values')]
    public function readsTheClosedSetAndTellsAbsentFromOff(mixed $value, ?bool $expected): void
    {
        $this->assertSame($expected, EnvironmentSwitch::read('KCODE_DOCKER', $value));
    }

    #[Test]
    public function refusesAnyOtherValueAndDoesNotRepeatIt(): void
    {
        try {
            EnvironmentSwitch::read('KCODE_NO_PROVISION', 'a-private-value');
            $this->fail('A value outside the closed set was accepted.');
        } catch (InvalidDevkitConfigurationException $failure) {
            $this->assertInstanceOf(Configuration::class, $failure);
            $this->assertSame('Invalid KCODE_NO_PROVISION: Expected 1, true, yes, on, 0, false, no or off.', $failure->getMessage());
        }
    }
}
