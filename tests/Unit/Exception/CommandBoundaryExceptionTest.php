<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\QualityScriptWorkspaceException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use Throwable;

#[CoversClass(QualityScriptWorkspaceException::class)]
final class CommandBoundaryExceptionTest extends TestCase
{
    /**
     * @param class-string $base
     * @param class-string $family
     */
    #[Test]
    #[DataProvider('commandFailures')]
    public function preservesFailureContracts(Throwable $exception, string $base, string $family, int $code, string $message): void
    {
        $this->assertInstanceOf($base, $exception);
        $this->assertInstanceOf($family, $exception);
        $this->assertSame($code, $exception->getCode());
        $this->assertSame($message, $exception->getMessage());
        $type = new ReflectionClass($exception);
        $this->assertTrue($type->isFinal());
        $constructor = $type->getConstructor();
        $this->assertNotNull($constructor);
        $this->assertTrue($constructor->isPrivate());
    }

    /** @return iterable<string, array{Throwable, class-string, class-string, int, string}> */
    public static function commandFailures(): iterable
    {
        yield 'QualityScriptWorkspaceException::directoryUnavailable' => [QualityScriptWorkspaceException::directoryUnavailable(), RuntimeException::class, Runtime::class, 9863, 'Cannot create quality-script directory.'];
        yield 'QualityScriptWorkspaceException::fileAllocationFailed' => [QualityScriptWorkspaceException::fileAllocationFailed(), RuntimeException::class, Runtime::class, 9863, 'Cannot allocate quality-script file.'];
        yield 'QualityScriptWorkspaceException::fileOutsideDirectory' => [QualityScriptWorkspaceException::fileOutsideDirectory(), RuntimeException::class, Runtime::class, 9863, 'Quality-script allocation escaped its requested directory.'];
        yield 'QualityScriptWorkspaceException::materializationFailed' => [QualityScriptWorkspaceException::materializationFailed(), RuntimeException::class, Runtime::class, 9863, 'Cannot materialize bundled quality script.'];
    }
}
