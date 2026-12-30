<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Documentation\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Visibility::class)]
#[CoversClass(DeclarationPrefix::class)]
final class VisibilityTest extends TestCase
{
    #[Test]
    public function isNarrowerWhenFewerCallersSeeIt(): void
    {
        $narrower = [];
        foreach (Visibility::cases() as $visibility) {
            foreach (Visibility::cases() as $other) {
                if ($visibility->isNarrowerThan($other)) {
                    $narrower[] = $visibility->value . ' than ' . $other->value;
                }
            }
        }

        $this->assertSame(['protected than public', 'private than public', 'private than protected'], $narrower);
    }

    #[Test]
    public function isPublicUnlessAModifierRestrictsTheReading(): void
    {
        $this->assertSame(Visibility::Public, new DeclarationPrefix()->visibility());
        $this->assertSame(Visibility::Public, new DeclarationPrefix([Modifier::Static, Modifier::PrivateSet])->visibility());
        $this->assertSame(Visibility::Protected, new DeclarationPrefix([Modifier::Final, Modifier::Protected])->visibility());
        $this->assertSame(Visibility::Private, new DeclarationPrefix([Modifier::Private, Modifier::Readonly])->visibility());
    }
}
