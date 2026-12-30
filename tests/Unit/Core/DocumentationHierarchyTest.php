<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationCompositionScope;
use KaririCode\Devkit\Core\DocumentationHierarchy;
use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Documentation\CompositionProblem;
use KaririCode\Devkit\Documentation\Hierarchy;
use KaririCode\Devkit\Documentation\HierarchyIssue;
use KaririCode\Devkit\Documentation\HierarchyRecord;
use KaririCode\Devkit\Documentation\HierarchyRelation;
use KaririCode\Devkit\Documentation\SymbolIndex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationHierarchy::class)]
#[CoversClass(DocumentationCompositionScope::class)]
#[CoversClass(CompositionProblem::class)]
#[CoversClass(Hierarchy::class)]
#[CoversClass(HierarchyIssue::class)]
#[CoversClass(HierarchyRecord::class)]
#[CoversClass(HierarchyRelation::class)]
#[CoversClass(SymbolIndex::class)]
final class DocumentationHierarchyTest extends DocumentationProjectTestCase
{
    #[Test]
    public function followsEachRelationOnceAndReportsTheOnesItCannotFollow(): void
    {
        $this->write('src/Hierarchy.php', <<<'PHP'
            <?php
            namespace Demo;

            interface Marker {}
            interface Contract extends Marker, \Vendor\Extra {}
            trait Inner {}
            trait Outer { use Inner; }
            class Base implements Contract { use Inner; }
            class Child extends BASE implements Contract, Marker { use Outer, Inner; }
            class First extends Second {}
            class Second extends First implements Marker {}
            class Wrong extends Contract { use Base; }
            enum State implements Marker { case On; }
            class Twin {}
            class Heir extends Twin implements Marker {}

            PHP);
        $this->write('src/Other.php', "<?php\nnamespace Demo;\n\nclass TWIN {}\n");
        $hierarchy = static fn(string $name, array $ancestors = [], array $interfaces = [], array $traits = [], array $issues = []): array => [
            'name' => $name, 'ancestors' => $ancestors, 'interfaces' => $interfaces, 'traits' => $traits, 'issues' => $issues, 'complete' => [] === $issues,
        ];
        $issue = static fn(string $from, string $relation, string $target, string $reason): array => ['from' => $from, 'relation' => $relation, 'target' => $target, 'reason' => $reason];
        $outside = $issue('Demo\\Contract', 'extends', 'Vendor\\Extra', 'outside-inventory');

        $this->assertSame([
            $hierarchy('Demo\\Marker'),
            $hierarchy('Demo\\Contract', interfaces: ['Demo\\Marker'], issues: [$outside]),
            $hierarchy('Demo\\Inner'),
            $hierarchy('Demo\\Outer', traits: ['Demo\\Inner']),
            $hierarchy('Demo\\Base', interfaces: ['Demo\\Contract', 'Demo\\Marker'], traits: ['Demo\\Inner'], issues: [$outside]),
            $hierarchy('Demo\\Child', ['Demo\\Base'], ['Demo\\Contract', 'Demo\\Marker'], ['Demo\\Inner', 'Demo\\Outer'], [$outside]),
            $hierarchy('Demo\\First', ['Demo\\Second'], ['Demo\\Marker'], issues: [$issue('Demo\\Second', 'extends', 'Demo\\First', 'cycle')]),
            $hierarchy('Demo\\Second', ['Demo\\First'], ['Demo\\Marker'], issues: [$issue('Demo\\First', 'extends', 'Demo\\Second', 'cycle')]),
            $hierarchy('Demo\\Wrong', issues: [$issue('Demo\\Wrong', 'extends', 'Demo\\Contract', 'kind-mismatch'), $issue('Demo\\Wrong', 'uses', 'Demo\\Base', 'kind-mismatch')]),
            $hierarchy('Demo\\State', interfaces: ['Demo\\Marker']),
            $hierarchy('Demo\\Twin', issues: [$issue('Demo\\Twin', 'root', 'Demo\\Twin', 'ambiguous')]),
            $hierarchy('Demo\\Heir', interfaces: ['Demo\\Marker'], issues: [$issue('Demo\\Heir', 'extends', 'Demo\\Twin', 'ambiguous')]),
            $hierarchy('Demo\\TWIN', issues: [$issue('Demo\\TWIN', 'root', 'Demo\\TWIN', 'ambiguous')]),
        ], array_map(HierarchyRecord::fields(...), new DocumentationHierarchy()->build(new DocumentationSymbols()->extract($this->root)->symbols)));
    }
}
