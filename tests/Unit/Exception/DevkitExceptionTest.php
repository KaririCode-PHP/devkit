<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Exception;

use KaririCode\Devkit\Exception\DevkitDirectoryNotWritableException;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\InvalidProjectManifestException;
use KaririCode\Devkit\Exception\ProjectManifestNotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

#[CoversClass(DevkitException::class)]
#[CoversClass(DevkitDirectoryNotWritableException::class)]
#[CoversClass(InvalidProjectManifestException::class)]
#[CoversClass(ProjectManifestNotFoundException::class)]
final class DevkitExceptionTest extends TestCase
{
    #[Test]
    public function projectNotDetectedNamesTheDirectoryAndTheMissingManifest(): void
    {
        $exception = ProjectManifestNotFoundException::atPath('/some/project/path');

        $this->assertSame('No composer.json found in "/some/project/path". Run from a PHP project root.', $exception->getMessage());
        $this->assertSame(9910, $exception->getCode());
    }

    #[Test]
    public function invalidManifestNamesTheDirectoryOfTheBrokenComposerJson(): void
    {
        $exception = InvalidProjectManifestException::atPath('/some/project/path');

        $this->assertSame('The composer.json in "/some/project/path" is not valid JSON. Fix the file and run again.', $exception->getMessage());
    }

    #[Test]
    public function directoryNotWritableNamesThePath(): void
    {
        $exception = DevkitDirectoryNotWritableException::atPath('/some/readonly/dir');

        $this->assertSame('Cannot write to "/some/readonly/dir". Check filesystem permissions.', $exception->getMessage());
    }

    #[Test]
    public function everyFactoryBuildsACodedRuntimeExceptionInTheCatchFamily(): void
    {
        foreach ([
            ProjectManifestNotFoundException::atPath('/a'),
            InvalidProjectManifestException::atPath('/b'),
            DevkitDirectoryNotWritableException::atPath('/c'),
        ] as $exception) {
            $this->assertInstanceOf(DevkitException::class, $exception);
            $this->assertTrue(new ReflectionClass($exception)->isFinal());
            $this->assertInstanceOf(RuntimeException::class, $exception);
        }
    }
}
