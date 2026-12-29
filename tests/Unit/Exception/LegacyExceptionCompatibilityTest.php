<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\ConfigurationException;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\InvalidDevkitConfigurationException;
use KaririCode\Devkit\Exception\PerformanceMeasurementException;
use KaririCode\Devkit\Exception\PerformanceRunFailureException;
use KaririCode\Devkit\Exception\ToolException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/** The abstract catch families remain available without arbitrary exception construction. */
#[CoversClass(ConfigurationException::class)]
#[CoversClass(DevkitException::class)]
#[CoversClass(ToolException::class)]
#[CoversClass(InvalidDevkitConfigurationException::class)]
#[CoversClass(PerformanceMeasurementException::class)]
#[CoversClass(PerformanceRunFailureException::class)]
final class LegacyExceptionCompatibilityTest extends TestCase
{
    #[Test]
    public function catchFamiliesCannotBeConstructedDirectly(): void
    {
        foreach ([DevkitException::class, ConfigurationException::class, PerformanceMeasurementException::class, ToolException::class] as $class) {
            $type = new ReflectionClass($class);
            $this->assertTrue($type->isAbstract());
            $this->assertFalse($type->isInstantiable());
            $this->assertTrue($type->getConstructor()?->isProtected());
        }
    }

    #[Test]
    public function canonicalFailuresKeepLegacyCatchTypesAndUsePrivateConstructors(): void
    {
        $configuration = InvalidDevkitConfigurationException::configurationMustReturnArray();
        $measurement = PerformanceRunFailureException::noMeasuredDelta(0, 0);

        $this->assertInstanceOf(ConfigurationException::class, $configuration);
        $this->assertInstanceOf(Configuration::class, $configuration);
        $this->assertInstanceOf(PerformanceMeasurementException::class, $measurement);
        $this->assertInstanceOf(Runtime::class, $measurement);
        $this->assertSame(9913, $configuration->getCode());
        $this->assertSame(9728, $measurement->getCode());
        $this->assertTrue(new ReflectionMethod(InvalidDevkitConfigurationException::class, '__construct')->isPrivate());
        $this->assertTrue(new ReflectionMethod(PerformanceRunFailureException::class, '__construct')->isPrivate());
    }
}
