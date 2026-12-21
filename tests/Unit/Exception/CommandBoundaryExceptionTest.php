<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\AdoptionReviewDocumentException;
use KaririCode\Devkit\Exception\AdoptionReviewModeException;
use KaririCode\Devkit\Exception\DastStartupException;
use KaririCode\Devkit\Exception\QualityScriptWorkspaceException;
use KaririCode\Devkit\Exception\ScanWorkspaceException;
use KaririCode\Devkit\Exception\UnknownQualityScriptException;
use KaririCode\Devkit\Exception\UnreadableScanDocumentException;
use KaririCode\Devkit\Exception\UnsupportedScanProviderException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use Throwable;

#[CoversClass(AdoptionReviewDocumentException::class)]
#[CoversClass(AdoptionReviewModeException::class)]
#[CoversClass(DastStartupException::class)]
#[CoversClass(QualityScriptWorkspaceException::class)]
#[CoversClass(ScanWorkspaceException::class)]
#[CoversClass(UnknownQualityScriptException::class)]
#[CoversClass(UnreadableScanDocumentException::class)]
#[CoversClass(UnsupportedScanProviderException::class)]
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
        yield 'AdoptionReviewModeException::invalidArguments' => [AdoptionReviewModeException::invalidArguments(), InvalidArgumentException::class, Configuration::class, 9860, 'Use adoption:review --help for usage.'];
        yield 'AdoptionReviewDocumentException::notLocalFile' => [AdoptionReviewDocumentException::notLocalFile(), InvalidArgumentException::class, Configuration::class, 9861, 'Expected a local JSON file.'];
        yield 'AdoptionReviewDocumentException::unreadableOrOversized' => [AdoptionReviewDocumentException::unreadableOrOversized(), InvalidArgumentException::class, Configuration::class, 9861, 'JSON file is unreadable or larger than 256 KiB.'];
        yield 'AdoptionReviewDocumentException::notJsonObject' => [AdoptionReviewDocumentException::notJsonObject(), InvalidArgumentException::class, Configuration::class, 9861, 'Expected a JSON object.'];
        yield 'UnknownQualityScriptException::commandNotBundled' => [UnknownQualityScriptException::commandNotBundled(), InvalidArgumentException::class, Configuration::class, 9862, 'Unknown bundled quality command.'];
        yield 'QualityScriptWorkspaceException::directoryUnavailable' => [QualityScriptWorkspaceException::directoryUnavailable(), RuntimeException::class, Runtime::class, 9863, 'Cannot create quality-script directory.'];
        yield 'QualityScriptWorkspaceException::fileAllocationFailed' => [QualityScriptWorkspaceException::fileAllocationFailed(), RuntimeException::class, Runtime::class, 9863, 'Cannot allocate quality-script file.'];
        yield 'QualityScriptWorkspaceException::fileOutsideDirectory' => [QualityScriptWorkspaceException::fileOutsideDirectory(), RuntimeException::class, Runtime::class, 9863, 'Quality-script allocation escaped its requested directory.'];
        yield 'QualityScriptWorkspaceException::materializationFailed' => [QualityScriptWorkspaceException::materializationFailed(), RuntimeException::class, Runtime::class, 9863, 'Cannot materialize bundled quality script.'];
        yield 'UnreadableScanDocumentException::policy' => [UnreadableScanDocumentException::policy(), InvalidArgumentException::class, Configuration::class, 9864, 'Unreadable policy.'];
        yield 'UnreadableScanDocumentException::authorization' => [UnreadableScanDocumentException::authorization(), InvalidArgumentException::class, Configuration::class, 9864, 'Unreadable authorization.'];
        yield 'DastStartupException::planNotWritable' => [DastStartupException::planNotWritable(), RuntimeException::class, Runtime::class, 9865, 'The plan cannot be written.'];
        yield 'DastStartupException::noFreeLoopbackPort' => [DastStartupException::noFreeLoopbackPort(), RuntimeException::class, Runtime::class, 9865, 'No free loopback port.'];
        yield 'UnsupportedScanProviderException::notSupported' => [UnsupportedScanProviderException::notSupported(), InvalidArgumentException::class, Configuration::class, 9866, 'Unsupported provider.'];
        yield 'UnreadableScanDocumentException::ownerDocument' => [UnreadableScanDocumentException::ownerDocument(), InvalidArgumentException::class, Configuration::class, 9864, 'Unreadable owner document.'];
        yield 'ScanWorkspaceException::directoryUnavailable' => [ScanWorkspaceException::directoryUnavailable(), InvalidArgumentException::class, Runtime::class, 9867, 'Workspace cannot be created.'];
        yield 'ScanWorkspaceException::phpUnavailable' => [ScanWorkspaceException::phpUnavailable(), InvalidArgumentException::class, Runtime::class, 9867, 'PHP runtime cannot be exposed to the tools.'];
    }
}
