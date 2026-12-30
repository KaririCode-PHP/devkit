<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use InvalidArgumentException;
use KaririCode\Devkit\Documentation\ReleaseTag;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReleaseTag::class)]
final class ReleaseTagTest extends TestCase
{
    #[Test]
    #[DataProvider('tags')]
    public function isAVersionWithoutBuildMetadata(string $text, bool $valid): void
    {
        $this->assertSame($valid ? $text : null, ReleaseTag::tryFrom($text)?->name);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function tags(): iterable
    {
        yield 'with a v' => ['v1.2.3', true];
        yield 'with an upper-case V' => ['V1.2.3', true];
        yield 'without a prefix' => ['1.2.3', true];
        yield 'pre-release' => ['v1.2.3-rc.1', true];
        yield 'pre-release of two words' => ['v0.10.0-beta-2', true];
        yield 'two numbers' => ['v1.2', false];
        yield 'leading zero' => ['v01.2.3', false];
        yield 'build metadata' => ['v1.2.3+build', false];
        yield 'empty pre-release' => ['v1.2.3-', false];
        yield 'a name' => ['latest', false];
        yield 'final line break' => ["v1.2.3\n", false];
        yield 'text before it' => [' v1.2.3', false];
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesATextThatIsNoVersion(): void
    {
        $this->assertSame('v1.2.3', ReleaseTag::from('v1.2.3')->name);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected a version tag such as v1.2.3.');
        ReleaseTag::from('latest');
    }
}
