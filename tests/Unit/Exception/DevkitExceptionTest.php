<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Exception;

use KaririCode\Devkit\Exception\DevkitException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(DevkitException::class)]
final class DevkitExceptionTest extends TestCase
{
    #[Test]
    public function projectNotDetectedNamesTheDirectoryAndTheMissingManifest(): void
    {
        $exception = DevkitException::projectNotDetected('/some/project/path');

        $this->assertSame('No composer.json found in "/some/project/path". Run from a PHP project root.', $exception->getMessage());
        $this->assertSame(0, $exception->getCode());
    }

    #[Test]
    public function invalidManifestNamesTheDirectoryOfTheBrokenComposerJson(): void
    {
        $exception = DevkitException::invalidManifest('/some/project/path');

        $this->assertSame('The composer.json in "/some/project/path" is not valid JSON. Fix the file and run again.', $exception->getMessage());
    }

    #[Test]
    public function directoryNotWritableNamesThePath(): void
    {
        $exception = DevkitException::directoryNotWritable('/some/readonly/dir');

        $this->assertSame('Cannot write to "/some/readonly/dir". Check filesystem permissions.', $exception->getMessage());
    }

    #[Test]
    public function everyFactoryBuildsARuntimeExceptionOfTheBaseClass(): void
    {
        foreach ([
            DevkitException::projectNotDetected('/a'),
            DevkitException::invalidManifest('/b'),
            DevkitException::directoryNotWritable('/c'),
        ] as $exception) {
            $this->assertSame(DevkitException::class, $exception::class);
            $this->assertInstanceOf(RuntimeException::class, $exception);
        }
    }
}
