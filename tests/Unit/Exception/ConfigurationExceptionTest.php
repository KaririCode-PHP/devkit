<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Exception;

use KaririCode\Devkit\Exception\ConfigurationException;
use KaririCode\Devkit\Exception\DevkitException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfigurationException::class)]
final class ConfigurationExceptionTest extends TestCase
{
    #[Test]
    public function invalidOverrideNamesTheKeyAndTheReason(): void
    {
        $exception = ConfigurationException::invalidOverride('phpstan_level', 'Expected integer, got string.');

        $this->assertSame('Invalid devkit.php key "phpstan_level": Expected integer, got string.', $exception->getMessage());
    }

    #[Test]
    public function fileNotReadableNamesThePath(): void
    {
        $exception = ConfigurationException::fileNotReadable('/etc/shadow');

        $this->assertSame('Configuration file not readable: /etc/shadow', $exception->getMessage());
    }

    #[Test]
    public function isADevkitException(): void
    {
        $this->assertInstanceOf(DevkitException::class, ConfigurationException::invalidOverride('key', 'reason'));
        $this->assertInstanceOf(DevkitException::class, ConfigurationException::fileNotReadable('/path'));
    }
}
