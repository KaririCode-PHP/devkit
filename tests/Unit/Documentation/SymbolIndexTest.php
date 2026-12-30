<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\CompositionProblem;
use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Documentation\NamespaceContext;
use KaririCode\Devkit\Documentation\Relationships;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\SymbolIndex;
use KaririCode\Devkit\Documentation\SymbolKind;
use KaririCode\Devkit\Documentation\TypeResolutions;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SymbolIndex::class)]
#[CoversClass(Symbol::class)]
final class SymbolIndexTest extends TestCase
{
    #[Test]
    public function findsTheOneDeclarationOfANameInAnyCaseOrSaysWhyThereIsNone(): void
    {
        $base = $this->symbol('Demo\\Base', SymbolKind::Class_);
        $twin = $this->symbol('Demo\\Twin', SymbolKind::Class_);
        $other = $this->symbol('Demo\\TWIN', SymbolKind::Class_);
        $index = new SymbolIndex([$base, $twin, $other]);

        $this->assertSame($base, $index->find('demo\\BASE', SymbolKind::Class_));
        $this->assertSame(CompositionProblem::KindMismatch, $index->find('Demo\\Base', SymbolKind::Interface));
        $this->assertSame(CompositionProblem::Ambiguous, $index->find('Demo\\Twin', SymbolKind::Interface));
        $this->assertSame(CompositionProblem::OutsideInventory, $index->find('Demo\\Missing', SymbolKind::Class_));
        $this->assertSame([$twin, $other], $index->named('Demo\\twin'));
        $this->assertSame([], $index->named('Demo\\Missing'));
    }

    #[Test]
    public function onlyAnInterfaceAndAnAbstractClassAreAbstract(): void
    {
        $this->assertTrue($this->symbol('Demo\\Contract', SymbolKind::Interface)->isAbstract());
        $this->assertTrue($this->symbol('Demo\\Base', SymbolKind::Class_, Modifier::Abstract, Modifier::Readonly)->isAbstract());
        $this->assertFalse($this->symbol('Demo\\Node', SymbolKind::Class_, Modifier::Final)->isAbstract());
        $this->assertFalse($this->symbol('Demo\\Shared', SymbolKind::Trait)->isAbstract());
    }

    private function symbol(string $name, SymbolKind $kind, Modifier ...$modifiers): Symbol
    {
        return new Symbol(
            name: $name,
            kind: $kind,
            source: new Source('src/Types.php', SourceRole::Implementation, Sha256::of('source')),
            line: 3,
            prefix: new DeclarationPrefix(array_values($modifiers)),
            methods: [],
            members: [],
            relationships: new Relationships(),
            resolved: new Relationships(),
            context: new NamespaceContext('Demo'),
            types: new TypeResolutions(),
        );
    }
}
