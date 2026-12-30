<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\PackageName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PackageName::class)]
final class PackageNameTest extends TestCase
{
    #[Test]
    public function tellsTheVendorFromTheProject(): void
    {
        $package = PackageName::tryFrom('example-1/library_2.x');

        $this->assertSame(['example-1/library_2.x', 'example-1', 'library_2.x'], [$package?->name, $package?->vendor, $package?->project]);
    }

    #[Test]
    public function takesTheSeparatorsThatTheDocumentationAlwaysTookAndComposerRefuses(): void
    {
        foreach (['example/library-', 'example/library_', 'example/foo---bar', 'example--1/library'] as $text) {
            $this->assertSame($text, PackageName::tryFrom($text)?->name);
        }
    }

    #[Test]
    public function isNotReadFromATextOfAnotherForm(): void
    {
        foreach (['', 'library', 'example/', '/library', 'Example/library', 'example/library/more', '-example/library', 'example/.library', "example/library\n", ' example/library'] as $text) {
            $this->assertNotInstanceOf(PackageName::class, PackageName::tryFrom($text), $text);
        }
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
