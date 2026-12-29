<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Exception;

use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\ToolException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(ToolException::class)]
final class ToolExceptionTest extends TestCase
{
    #[Test]
    public function historicalFamilyRetainsItsCatchTypeWithoutUncodedFactories(): void
    {
        $type = new ReflectionClass(ToolException::class);
        $this->assertTrue($type->isSubclassOf(DevkitException::class));
        $this->assertFalse($type->isInstantiable());
        $this->assertFalse($type->hasMethod('binaryNotFound'));
        $this->assertFalse($type->hasMethod('executionFailed'));
    }
}
