<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\ComponentRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ComponentRepository::class)]
final class ComponentRepositoryTest extends TestCase
{
    #[Test]
    #[DataProvider('repositories')]
    public function publishesThePackageOfItsNameUnderTheVendorOfTheComponents(string $text, string $package): void
    {
        $repository = ComponentRepository::tryFrom($text);

        $this->assertInstanceOf(ComponentRepository::class, $repository);
        $this->assertSame($text, $repository->name);
        $this->assertTrue($repository->publishes($package));
        foreach (['kariricode/other', 'other/devkit', $package . '-fork', 'x' . $package, strtoupper($package), ''] as $other) {
            $this->assertFalse($repository->publishes($other), $other);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function repositories(): iterable
    {
        yield 'as GitHub shows it' => ['KaririCode-PHP/devkit', 'kariricode/devkit'];
        yield 'another case, which GitHub does not tell apart' => ['karIriCode-php/DevKit', 'kariricode/devkit'];
        yield 'digits and hyphens' => ['KaririCode-PHP/http2-client', 'kariricode/http2-client'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('otherTexts')]
    public function isNotReadFromAnyOtherText(string $text): void
    {
        $this->assertNull(ComponentRepository::tryFrom($text));
    }

    /** @return iterable<string, array{string}> */
    public static function otherTexts(): iterable
    {
        yield 'nothing' => [''];
        yield 'another owner' => ['other/database'];
        yield 'only the owner' => ['KaririCode-PHP/'];
        yield 'a longer owner' => ['xKaririCode-PHP/database'];
        yield 'a name that starts with a digit' => ['KaririCode-PHP/2fa'];
        yield 'an address' => ['https://github.com/KaririCode-PHP/database'];
        yield 'a path under it' => ['KaririCode-PHP/database/tree/main'];
        yield 'a line break after it' => ["KaririCode-PHP/database\n"];
    }
}
