<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationNamespaceGraph;
use KaririCode\Devkit\Documentation\Architecture;
use KaririCode\Devkit\Documentation\ArchitectureRecord;
use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\Dependency;
use KaririCode\Devkit\Documentation\DependencyRelation;
use KaririCode\Devkit\Documentation\DependencyStatus;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Documentation\NamespaceContext;
use KaririCode\Devkit\Documentation\NamespaceGraph;
use KaririCode\Devkit\Documentation\NamespaceMetrics;
use KaririCode\Devkit\Documentation\ReferenceCount;
use KaririCode\Devkit\Documentation\ReferenceCountRecord;
use KaririCode\Devkit\Documentation\ReferenceGraph;
use KaririCode\Devkit\Documentation\Relationships;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\SymbolKind;
use KaririCode\Devkit\Documentation\TypeResolutions;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationNamespaceGraph::class)]
#[CoversClass(ArchitectureRecord::class)]
#[CoversClass(NamespaceGraph::class)]
#[CoversClass(NamespaceMetrics::class)]
#[CoversClass(ReferenceCount::class)]
#[CoversClass(ReferenceCountRecord::class)]
#[CoversClass(ReferenceGraph::class)]
#[CoversClass(KnowledgeSection::class)]
final class DocumentationNamespaceGraphTest extends TestCase
{
    #[Test]
    public function aggregatesTheInternalReferencesBetweenNamespaces(): void
    {
        $symbols = [
            $this->symbol('Demo\\Infra\\Store', SymbolKind::Class_),
            $this->symbol('Demo\\Domain\\Model', SymbolKind::Class_),
            $this->symbol('Demo\\Domain\\Contract', SymbolKind::Interface),
            $this->symbol('Demo\\Domain\\Base', SymbolKind::Class_, Modifier::Abstract),
            $this->symbol('Demo\\Domain\\Shared', SymbolKind::Trait),
            $this->symbol('demo\\infra\\Mapper', SymbolKind::Class_),
            $this->symbol('Demo\\Infra\\Cache', SymbolKind::Class_),
            $this->symbol('Demo\\Util\\Helper', SymbolKind::Trait),
            $this->symbol('Script', SymbolKind::Class_),
            $this->symbol('Demo\\Alone\\Island', SymbolKind::Enum),
        ];
        $edges = [
            $this->edge('Demo\\Infra\\Cache', 'Demo\\Util\\Helper', DependencyStatus::Internal),
            $this->edge('Demo\\Domain\\Model', 'Demo\\Infra\\Store', DependencyStatus::Internal),
            $this->edge('Demo\\Infra\\Store', 'Demo\\Domain\\Contract', DependencyStatus::Internal),
            $this->edge('Demo\\Infra\\Cache', 'Demo\\Domain\\Contract', DependencyStatus::Internal),
            $this->edge('Demo\\Infra\\Store', 'Demo\\Domain\\Base', DependencyStatus::Internal),
            $this->edge('Demo\\Domain\\Model', 'Demo\\Domain\\Contract', DependencyStatus::Internal),
            $this->edge('Demo\\Domain\\Model', 'Vendor\\Missing', DependencyStatus::OutsideInventory),
            $this->edge('Demo\\Infra\\Store', 'Demo\\Twin', DependencyStatus::Ambiguous),
            $this->edge('Demo\\Util\\Helper', 'Demo\\Infra\\Store', DependencyStatus::Internal),
            $this->edge('Script', 'Demo\\Domain\\Model', DependencyStatus::Internal),
            $this->edge('demo\\infra\\Mapper', 'Demo\\Util\\Helper', DependencyStatus::Internal),
        ];

        $graph = new DocumentationNamespaceGraph()->build($symbols, $edges);

        $this->assertSame([
            'nodes' => [
                ['name' => '', 'declarations' => 1, 'classLike' => 1, 'abstract' => 0, 'incoming' => 0, 'outgoing' => 1, 'instability' => 1.0, 'abstractness' => 0.0, 'distance' => 0.0],
                ['name' => 'Demo\\Alone', 'declarations' => 1, 'classLike' => 0, 'abstract' => 0, 'incoming' => 0, 'outgoing' => 0, 'instability' => null, 'abstractness' => null, 'distance' => null],
                ['name' => 'Demo\\Domain', 'declarations' => 4, 'classLike' => 3, 'abstract' => 2, 'incoming' => 2, 'outgoing' => 1, 'instability' => 0.3333, 'abstractness' => 0.6667, 'distance' => 0.0],
                ['name' => 'Demo\\Infra', 'declarations' => 3, 'classLike' => 3, 'abstract' => 0, 'incoming' => 2, 'outgoing' => 2, 'instability' => 0.5, 'abstractness' => 0.0, 'distance' => 0.5],
                ['name' => 'Demo\\Util', 'declarations' => 1, 'classLike' => 0, 'abstract' => 0, 'incoming' => 1, 'outgoing' => 1, 'instability' => 0.5, 'abstractness' => null, 'distance' => null],
            ],
            'edges' => [
                ['from' => '', 'to' => 'Demo\\Domain', 'references' => 1],
                ['from' => 'Demo\\Domain', 'to' => 'Demo\\Infra', 'references' => 1],
                ['from' => 'Demo\\Infra', 'to' => 'Demo\\Domain', 'references' => 3],
                ['from' => 'Demo\\Infra', 'to' => 'Demo\\Util', 'references' => 2],
                ['from' => 'Demo\\Util', 'to' => 'Demo\\Infra', 'references' => 1],
            ],
            'cycles' => [['Demo\\Domain', 'Demo\\Infra', 'Demo\\Util']],
        ], ArchitectureRecord::fields(new Architecture([], [], [], [], $graph))['namespaces']);
    }

    private function symbol(string $name, SymbolKind $kind, Modifier ...$modifiers): Symbol
    {
        return new Symbol(
            name: $name,
            kind: $kind,
            source: new Source('src/Model.php', SourceRole::Implementation, Sha256::of('source')),
            line: 1,
            prefix: new DeclarationPrefix(array_values($modifiers)),
            methods: [],
            members: [],
            relationships: new Relationships(),
            resolved: new Relationships(),
            context: new NamespaceContext(),
            types: new TypeResolutions(),
        );
    }

    private function edge(string $from, string $to, DependencyStatus $status): Dependency
    {
        return new Dependency($from, $to, DependencyRelation::PropertyType, 'src/Model.php', 1, 'peer', $status);
    }
}
