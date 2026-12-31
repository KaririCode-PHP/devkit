<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationArchitecture;
use KaririCode\Devkit\Core\DocumentationDependencySite;
use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Documentation\Architecture;
use KaririCode\Devkit\Documentation\ArchitectureRecord;
use KaririCode\Devkit\Documentation\Dependency;
use KaririCode\Devkit\Documentation\DependencyRecord;
use KaririCode\Devkit\Documentation\DependencyStatus;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\ReferenceGraph;
use KaririCode\Devkit\Documentation\SymbolCoupling;
use KaririCode\Devkit\Documentation\SymbolIndex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationArchitecture::class)]
#[CoversClass(DocumentationDependencySite::class)]
#[CoversClass(Architecture::class)]
#[CoversClass(ArchitectureRecord::class)]
#[CoversClass(Dependency::class)]
#[CoversClass(DependencyRecord::class)]
#[CoversClass(DependencyStatus::class)]
#[CoversClass(ReferenceGraph::class)]
#[CoversClass(SymbolCoupling::class)]
#[CoversClass(SymbolIndex::class)]
#[CoversClass(KnowledgeSection::class)]
final class DocumentationArchitectureTest extends DocumentationProjectTestCase
{
    #[Test]
    public function classifiesEachDeclaredDependencyAndCountsTheCouplingOfEachDeclaration(): void
    {
        $this->write('src/Model.php', <<<'PHP'
            <?php
            namespace Demo;

            interface Contract {}
            trait Shared { public function copy(): self|static|Base {} }
            abstract class Base {}
            final class Node extends Base implements Contract, \Vendor\Marker
            {
                use Shared;
                public const int LIMIT = 3;
                public ?Leaf $next = null;
                public $untyped;
                public function link(leaf $leaf, int $depth, \Vendor\External $external): self|node|Twin|parent|static {}
                public function plain($value) {}
            }
            class Leaf { public Node $parent; }
            class Twin {}

            PHP);
        $this->write('src/Other.php', "<?php\nnamespace Demo;\n\nclass TWIN {}\n");
        $sha256 = hash_file('sha256', $this->root . '/src/Model.php');
        $edge = static fn(string $from, string $to, string $relation, int $line, ?string $member, string $status): array => [
            'from' => $from, 'to' => $to, 'relation' => $relation, 'path' => 'src/Model.php', 'line' => $line, 'member' => $member, 'status' => $status,
        ];
        $node = static fn(string $name, string $kind, bool $abstract, int $line, int $incoming, int $outgoing, int $external, int $ambiguous): array => [
            'name' => $name, 'kind' => $kind, 'abstract' => $abstract, 'path' => 'src/Model.php', 'line' => $line, 'sha256' => $sha256,
            'incoming' => $incoming, 'outgoing' => $outgoing, 'external' => $external, 'ambiguous' => $ambiguous,
        ];

        $report = ArchitectureRecord::fields(new DocumentationArchitecture()->build(new DocumentationSymbols()->extract($this->root)->symbols));

        $this->assertSame(['schemaVersion', 'nodes', 'edges', 'cycles', 'ambiguous', 'namespaces'], array_keys($report));
        $this->assertSame('1.1', $report['schemaVersion']);
        $this->assertSame([
            $node('Demo\\Base', 'class', true, 6, 2, 0, 0, 0),
            $node('Demo\\Contract', 'interface', true, 4, 1, 0, 0, 0),
            $node('Demo\\Leaf', 'class', false, 16, 1, 1, 0, 0),
            $node('Demo\\Node', 'class', false, 7, 1, 4, 2, 1),
            $node('Demo\\Shared', 'trait', false, 5, 1, 1, 0, 0),
        ], $report['nodes']);
        $this->assertSame([
            $edge('Demo\\Leaf', 'Demo\\Node', 'property-type', 16, 'parent', 'internal'),
            $edge('Demo\\Node', 'Demo\\Base', 'extends', 7, null, 'internal'),
            $edge('Demo\\Node', 'Demo\\Contract', 'implements', 7, null, 'internal'),
            $edge('Demo\\Node', 'Vendor\\Marker', 'implements', 7, null, 'outside-inventory'),
            $edge('Demo\\Node', 'Demo\\Shared', 'trait-use', 9, null, 'internal'),
            $edge('Demo\\Node', 'Demo\\Twin', 'return-type', 13, 'link', 'ambiguous'),
            $edge('Demo\\Node', 'Demo\\Base', 'return-type', 13, 'link', 'internal'),
            $edge('Demo\\Node', 'Demo\\Leaf', 'parameter-type', 13, 'link:$leaf', 'internal'),
            $edge('Demo\\Node', 'Vendor\\External', 'parameter-type', 13, 'link:$external', 'outside-inventory'),
            $edge('Demo\\Node', 'Demo\\Leaf', 'property-type', 11, 'next', 'internal'),
            $edge('Demo\\Shared', 'Demo\\Base', 'return-type', 5, 'copy', 'internal'),
        ], $report['edges']);
        $this->assertSame([['Demo\\Leaf', 'Demo\\Node']], $report['cycles']);
        $this->assertSame(['Demo\\Twin'], $report['ambiguous']);
        $this->assertSame([
            'nodes' => [['name' => 'Demo', 'declarations' => 5, 'classLike' => 4, 'abstract' => 2, 'incoming' => 0, 'outgoing' => 0, 'instability' => null, 'abstractness' => 0.5, 'distance' => null]],
            'edges' => [],
            'cycles' => [],
        ], $report['namespaces']);
    }
}
