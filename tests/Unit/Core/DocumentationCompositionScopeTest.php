<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationCompositionScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationCompositionScope::class)]
final class DocumentationCompositionScopeTest extends TestCase
{
    #[Test]
    public function entersADeclarationInANewScopeAndLeavesTheOuterOneAsItWas(): void
    {
        $outer = new DocumentationCompositionScope(['demo\\base' => [], 'demo\\child' => []]);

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
        $scope = new DocumentationCompositionScope([])->enter('demo\\loop')->enter('demo\\loop');

        $this->assertSame(['demo\\loop' => true], $scope->active);
    }
}
