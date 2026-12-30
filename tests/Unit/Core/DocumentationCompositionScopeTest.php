<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationCompositionScope;
use KaririCode\Devkit\Documentation\SymbolIndex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationCompositionScope::class)]
#[CoversClass(SymbolIndex::class)]
final class DocumentationCompositionScopeTest extends TestCase
{
    #[Test]
    public function entersADeclarationInANewScopeAndLeavesTheOuterOneAsItWas(): void
    {
        $outer = new DocumentationCompositionScope(new SymbolIndex([]));

        $inner = $outer->enter('demo\\child');
        $innermost = $inner->enter('demo\\base');

        $this->assertNotSame($outer, $inner);
        $this->assertSame([], $outer->active);
        $this->assertSame(['demo\\child' => true], $inner->active);
        $this->assertSame(['demo\\child' => true, 'demo\\base' => true], $innermost->active);
        $this->assertSame($outer->index, $innermost->index);
    }

    #[Test]
    public function entersADeclarationOnceWhenItComesBack(): void
    {
        $scope = new DocumentationCompositionScope(new SymbolIndex([]))->enter('demo\\loop')->enter('demo\\loop');

        $this->assertSame(['demo\\loop' => true], $scope->active);
    }
}
