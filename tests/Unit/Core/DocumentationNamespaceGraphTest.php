<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationNamespaceGraph;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationNamespaceGraph::class)]
final class DocumentationNamespaceGraphTest extends TestCase
{
    #[Test]
    public function aggregatesTheInternalReferencesBetweenNamespaces(): void
    {
        $nodes = [
            $this->node('Demo\\Infra\\Store', 'class', false),
            $this->node('Demo\\Domain\\Model', 'class', false),
            $this->node('Demo\\Domain\\Contract', 'interface', true),
            $this->node('Demo\\Domain\\Base', 'class', true),
            $this->node('Demo\\Domain\\Shared', 'trait', false),
            $this->node('demo\\infra\\Mapper', 'class', false),
            $this->node('Demo\\Infra\\Cache', 'class', false),
            $this->node('Demo\\Util\\Helper', 'trait', false),
            $this->node('Script', 'class', false),
            $this->node('Demo\\Alone\\Island', 'enum', false),
        ];
        $edges = [
            $this->edge('Demo\\Infra\\Cache', 'Demo\\Util\\Helper', 'internal'),
            $this->edge('Demo\\Domain\\Model', 'Demo\\Infra\\Store', 'internal'),
            $this->edge('Demo\\Infra\\Store', 'Demo\\Domain\\Contract', 'internal'),
            $this->edge('Demo\\Infra\\Cache', 'Demo\\Domain\\Contract', 'internal'),
            $this->edge('Demo\\Infra\\Store', 'Demo\\Domain\\Base', 'internal'),
            $this->edge('Demo\\Domain\\Model', 'Demo\\Domain\\Contract', 'internal'),
            $this->edge('Demo\\Domain\\Model', 'Vendor\\Missing', 'outside-inventory'),
            $this->edge('Demo\\Infra\\Store', 'Demo\\Twin', 'ambiguous'),
            $this->edge('Demo\\Util\\Helper', 'Demo\\Infra\\Store', 'internal'),
            $this->edge('Script', 'Demo\\Domain\\Model', 'internal'),
            $this->edge('demo\\infra\\Mapper', 'Demo\\Util\\Helper', 'internal'),
        ];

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
        ], new DocumentationNamespaceGraph()->build($nodes, $edges));
    }

    /** @return array{name: string, kind: string, abstract: bool, path: string, line: int, sha256: string, incoming: int, outgoing: int, external: int, ambiguous: int} */
    private function node(string $name, string $kind, bool $abstract): array
    {
        return [
            'name' => $name, 'kind' => $kind, 'abstract' => $abstract, 'path' => 'src/Model.php', 'line' => 1, 'sha256' => 'digest',
            'incoming' => 0, 'outgoing' => 0, 'external' => 0, 'ambiguous' => 0,
        ];
    }

    /** @return array{from: string, to: string, relation: string, path: string, line: int, member: ?string, status: string} */
    private function edge(string $from, string $to, string $status): array
    {
        return ['from' => $from, 'to' => $to, 'relation' => 'property-type', 'path' => 'src/Model.php', 'line' => 1, 'member' => 'peer', 'status' => $status];
    }
}
