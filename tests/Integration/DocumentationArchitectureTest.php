<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationArchitectureCommand;
use KaririCode\Devkit\Core\DocumentationArchitecture;
use KaririCode\Devkit\Core\DocumentationArchitectureBoundaries;
use KaririCode\Devkit\Core\DocumentationDependencyCycles;
use KaririCode\Devkit\Core\DocumentationNamespaceGraph;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationArchitectureCommand::class)]
#[CoversClass(DocumentationArchitecture::class)]
#[CoversClass(DocumentationArchitectureBoundaries::class)]
#[CoversClass(DocumentationDependencyCycles::class)]
#[CoversClass(DocumentationNamespaceGraph::class)]
final class DocumentationArchitectureTest extends KcodeTestCase
{
    #[Test]
    public function derivesScopedGraphWithUniqueCouplingAndStrongComponents(): void
    {
        file_put_contents($this->projectRoot . '/src/Types.php', <<<'PHP'
            <?php
            namespace Demo;
            interface Contract {}
            trait Shared {}
            class A implements Contract
            {
                use Shared;
                public B $peer;
                public function connect(B $peer, \Vendor\External $external): B {}
                public function own(): self {}
                public function ambiguous(): Duplicate {}
            }
            class B { public C $peer; }
            class C { public a $peer; }
            class D extends A {}
            class Duplicate {}
            PHP);
        file_put_contents($this->projectRoot . '/src/Other.php', '<?php namespace Demo; class DUPLICATE {}');

        $result = $this->kcode(['docs:architecture']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $nodes = array_column($report['nodes'], null, 'name');
        $this->assertSame(3, $nodes['Demo\\A']['outgoing']);
        $this->assertSame(2, $nodes['Demo\\A']['incoming']);
        $this->assertSame(1, $nodes['Demo\\A']['external']);
        $this->assertSame(1, $nodes['Demo\\A']['ambiguous']);
        $this->assertSame([['Demo\\A', 'Demo\\B', 'Demo\\C']], $report['cycles']);
        $this->assertCount(1, $report['ambiguous']);
        $this->assertCount(6, $nodes);
        $this->assertContains('parameter-type', array_column($report['edges'], 'relation'));
        $this->assertContains('return-type', array_column($report['edges'], 'relation'));
        $this->assertContains('property-type', array_column($report['edges'], 'relation'));
        $this->assertContains('trait-use', array_column($report['edges'], 'relation'));
        $this->assertContains('outside-inventory', array_column($report['edges'], 'status'));
        $this->assertContains('ambiguous', array_column($report['edges'], 'status'));
        $this->assertSame($result['stdout'], $this->kcode(['docs:architecture'])['stdout']);
        $this->assertSame('', $this->composerCalls());
        $this->assertSame('', $this->dockerCalls());
    }

    #[Test]
    public function aggregatesNamespacesAndChecksExplicitBoundaries(): void
    {
        file_put_contents($this->projectRoot . '/src/Layers.php', <<<'PHP'
            <?php
            namespace Demo\Domain {
                interface Contract {}
                abstract class Base {}
                class Model { public \Demo\Infrastructure\Store $store; }
            }
            namespace Demo\Infrastructure {
                class Store implements \Demo\Domain\Contract {}
            }
            namespace Demo\DomainExtra {
                class Unrelated { public \Demo\Infrastructure\Store $store; }
            }
            namespace Demo\Isolated {
                trait Shared {}
            }
            PHP);

        $result = $this->kcode(['docs:architecture', '--forbid=Demo\Domain:Demo\Infrastructure']);
        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('1.1', $report['schemaVersion']);
        $groups = array_column($report['namespaces']['nodes'], null, 'name');
        $this->assertSame(3, $groups['Demo\\Domain']['declarations']);
        $this->assertSame(0.6667, $groups['Demo\\Domain']['abstractness']);
        $this->assertSame(0.5, $groups['Demo\\Domain']['instability']);
        $this->assertSame(0.1667, $groups['Demo\\Domain']['distance']);
        $this->assertNull($groups['Demo\\Isolated']['distance']);
        $this->assertSame(2, $groups['Demo\\Infrastructure']['incoming']);
        $this->assertNull($groups['Demo\\Isolated']['abstractness']);
        $this->assertNull($groups['Demo\\Isolated']['instability']);
        $this->assertSame([['Demo\\Domain', 'Demo\\Infrastructure']], $report['namespaces']['cycles']);
        $this->assertCount(1, $report['boundaries']['violations']);
        $this->assertSame('Demo\\Domain\\Model', $report['boundaries']['violations'][0]['edge']['from']);
        $this->assertSame(0, $this->kcode(['docs:architecture'])['exitCode']);
        $this->assertSame(1, $this->kcode(['docs:architecture', '--forbid=Invalid'])['exitCode']);
    }

    #[Test]
    public function printsItsUsageAndPurpose(): void
    {
        $result = $this->kcode(['docs:architecture', '--help']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame("Usage: kcode docs:architecture [--forbid=SourceNamespace:TargetNamespace]\n\nIndex declaration dependencies, coupling and cycles (host, JSON)\n", $result['stdout']);
    }
}
