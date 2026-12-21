<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\ConfigurationException;
use KaririCode\Devkit\Exception\InvalidDevkitConfigurationException;
use KaririCode\Devkit\Exception\PerformanceMeasurementException;
use KaririCode\Devkit\Exception\PerformanceRunFailureException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

/** Compatibility of direct construction and polymorphic catches across the minor release. */
#[CoversClass(ConfigurationException::class)]
#[CoversClass(InvalidDevkitConfigurationException::class)]
#[CoversClass(PerformanceMeasurementException::class)]
#[CoversClass(PerformanceRunFailureException::class)]
final class LegacyExceptionCompatibilityTest extends TestCase
{
    #[Test]
    public function legacyConstructorsRetainNamedParametersCodeAndCause(): void
    {
        $cause = new RuntimeException('legacy cause');
        $configuration = new ConfigurationException(message: 'legacy configuration', code: 17, previous: $cause);
        $measurement = new PerformanceMeasurementException(message: 'legacy measurement', code: 23, previous: $cause);

        $this->assertSame(['legacy configuration', 17, $cause], [$configuration->getMessage(), $configuration->getCode(), $configuration->getPrevious()]);
        $this->assertSame(['legacy measurement', 23, $cause], [$measurement->getMessage(), $measurement->getCode(), $measurement->getPrevious()]);
        $this->assertSame(0, ConfigurationException::invalidOverride('profile', 'legacy reason')->getCode());
        $this->assertSame(0, ConfigurationException::fileNotReadable('/path')->getCode());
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
