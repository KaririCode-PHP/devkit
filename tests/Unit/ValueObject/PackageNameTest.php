<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\ValueObject;

use KaririCode\Devkit\ValueObject\PackageName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PackageName::class)]
final class PackageNameTest extends TestCase
{
    #[Test]
    #[DataProvider('canonicalNames')]
    public function keepsTheVendorAndTheProjectOfAName(string $text, string $vendor, string $project): void
    {
        $package = PackageName::tryFrom($text);

        $this->assertInstanceOf(PackageName::class, $package);
        $this->assertSame([$text, $vendor, $project], [$package->name, $package->vendor, $package->project]);
        $this->assertTrue($package->isCanonical());
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function canonicalNames(): iterable
    {
        yield 'a component' => ['kariricode/devkit', 'kariricode', 'devkit'];
        yield 'separators in both parts' => ['some-vendor.io/a_b.c--d-3', 'some-vendor.io', 'a_b.c--d-3'];
        yield 'digits' => ['0x/7zip', '0x', '7zip'];
    }

    /** Locks and exports hold names that Composer refuses in a manifest: they are read, and told apart. */
    #[Test]
    public function takesTheSeparatorsThatComposerRefusesAndSaysSo(): void
    {
        foreach (['example/library-', 'example/library_', 'example/foo---bar', 'example--1/library', 'example/a..b'] as $text) {
            $package = PackageName::tryFrom($text);

            $this->assertInstanceOf(PackageName::class, $package);
            $this->assertSame($text, $package->name);
            $this->assertFalse($package->isCanonical(), $text);
        }
    }

    #[Test]
    #[DataProvider('otherTexts')]
    public function isNotReadFromATextOfAnotherForm(string $text): void
    {
        $this->assertNotInstanceOf(PackageName::class, PackageName::tryFrom($text));
    }

    /** @return iterable<string, array{string}> */
    public static function otherTexts(): iterable
    {
        yield 'nothing' => [''];
        yield 'no vendor' => ['library'];
        yield 'an empty vendor' => ['/library'];
        yield 'an empty project' => ['example/'];
        yield 'two slashes' => ['example//library'];
        yield 'an upper-case letter' => ['Example/library'];
        yield 'a third part' => ['example/library/more'];
        yield 'a vendor that starts with a separator' => ['-example/library'];
        yield 'a project that starts with a separator' => ['example/.library'];
        yield 'a line break after it' => ["example/library\n"];
        yield 'a space before it' => [' example/library'];
    }

    #[Test]
    public function isTheSameWhenTheTextIs(): void
    {
        $package = PackageName::tryFrom('example/library');
        $same = PackageName::tryFrom('example/library');
        $other = PackageName::tryFrom('example/other');
        $this->assertInstanceOf(PackageName::class, $package);
        $this->assertInstanceOf(PackageName::class, $same);
        $this->assertInstanceOf(PackageName::class, $other);

        $this->assertTrue($package->equals($same));
        $this->assertFalse($package->equals($other));
    }
}
