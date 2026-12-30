<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\PackageName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PackageName::class)]
final class PackageNameTest extends TestCase
{
    #[Test]
    #[DataProvider('names')]
    public function keepsTheVendorAndTheProjectOfAName(string $text, string $vendor, string $project): void
    {
        $package = PackageName::tryFrom($text);

        $this->assertInstanceOf(PackageName::class, $package);
        $this->assertSame([$text, $vendor, $project], [$package->name, $package->vendor, $package->project]);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function names(): iterable
    {
        yield 'a component' => ['kariricode/devkit', 'kariricode', 'devkit'];
        yield 'separators in both parts' => ['some-vendor.io/a_b.c--d-3', 'some-vendor.io', 'a_b.c--d-3'];
        yield 'digits' => ['0x/7zip', '0x', '7zip'];
    }

    #[Test]
    #[DataProvider('otherTexts')]
    public function isNotReadFromATextComposerRefuses(string $text): void
    {
        $this->assertNull(PackageName::tryFrom($text));
    }

    /** @return iterable<string, array{string}> */
    public static function otherTexts(): iterable
    {
        yield 'nothing' => [''];
        yield 'no vendor' => ['devkit'];
        yield 'an empty project' => ['kariricode/'];
        yield 'two separators' => ['kariricode//database'];
        yield 'an upper-case letter' => ['KaririCode/database'];
        yield 'three hyphens' => ['other/foo---bar'];
        yield 'two hyphens in the vendor' => ['other--vendor/foo'];
        yield 'a hyphen at the end' => ['kariricode/database-'];
        yield 'a third part' => ['kariricode/database/driver'];
        yield 'a line break after it' => ["kariricode/database\n"];
    }
}
