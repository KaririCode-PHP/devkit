<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Exception;

use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\ToolException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ToolException::class)]
final class ToolExceptionTest extends TestCase
{
    #[Test]
    public function binaryNotFoundNamesTheToolAndHowToGetIt(): void
    {
        $exception = ToolException::binaryNotFound('phpunit');

        $this->assertSame('Tool "phpunit" binary not found. Ensure the PHAR is intact or install the tool globally.', $exception->getMessage());
        $this->assertSame(0, $exception->getCode());
    }

    #[Test]
    public function executionFailedCarriesTheExitCodeAndTheTrimmedOutput(): void
    {
        $exception = ToolException::executionFailed('phpstan', 1, "  Analysis failed\n");

        $this->assertSame('Tool "phpstan" exited with code 1: Analysis failed', $exception->getMessage());
        $this->assertSame(1, $exception->getCode());
    }

    #[Test]
    public function executionFailedWithoutOutputSaysSo(): void
    {
        foreach (['', " \n\t"] as $output) {
            $exception = ToolException::executionFailed('rector', 2, $output);

            $this->assertSame('Tool "rector" exited with code 2: (no output)', $exception->getMessage());
            $this->assertSame(2, $exception->getCode());
        }
    }

    #[Test]
    public function isADevkitException(): void
    {
        $this->assertInstanceOf(DevkitException::class, ToolException::binaryNotFound('phpunit'));
        $this->assertInstanceOf(DevkitException::class, ToolException::executionFailed('phpunit', 1, ''));
    }
}
