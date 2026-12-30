<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationKnowledgeExport;
use KaririCode\Devkit\Core\DocumentationKnowledgeFederation;
use KaririCode\Devkit\Core\DocumentationKnowledgeIntegrity;
use KaririCode\Devkit\Documentation\AdmittedExport;
use KaririCode\Devkit\Documentation\ComponentCoupling;
use KaririCode\Devkit\Documentation\ComponentDependency;
use KaririCode\Devkit\Documentation\ComponentGraph;
use KaririCode\Devkit\Documentation\ComponentSymbol;
use KaririCode\Devkit\Documentation\ExportedInventoryProblem;
use KaririCode\Devkit\Documentation\Federation;
use KaririCode\Devkit\Documentation\FederationRecord;
use KaririCode\Devkit\Documentation\KnowledgeExportRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationKnowledgeFederation::class)]
#[CoversClass(AdmittedExport::class)]
#[CoversClass(ComponentCoupling::class)]
#[CoversClass(ComponentDependency::class)]
#[CoversClass(ComponentGraph::class)]
#[CoversClass(ComponentSymbol::class)]
#[CoversClass(Federation::class)]
#[CoversClass(FederationRecord::class)]
#[CoversClass(DocumentationKnowledgeIntegrity::class)]
#[CoversClass(ExportedInventoryProblem::class)]
final class DocumentationKnowledgeFederationTest extends DocumentationProjectTestCase
{
    #[Test]
    public function resolvesReferencesAcrossAdmittedComponents(): void
    {
        $app = $this->component('example/app', '<?php namespace App; class Service { public \Lib\Contract $contract; public \Shared\Twin $twin; public \Nowhere\Thing $thing; public \Lib\Contract $again; }');
        $lib = $this->component('example/lib', '<?php namespace Lib; interface Contract {} class Twin {} class User { public \App\Service $service; }');
        $other = $this->component('example/other', '<?php namespace Shared; class Twin {}');
        $twin = $this->component('example/twin', '<?php namespace Shared; class TWIN {} class Extra { public \Shared\Twin $twin; }');

        $report = FederationRecord::fields(new DocumentationKnowledgeFederation()->build([$lib, $app, $other, $twin]));

        $this->assertSame('1.1', $report['schemaVersion']);
        $this->assertFalse($report['publicationRequired']);
        $this->assertTrue($report['passed']);
        $this->assertSame([], $report['issues']);
        $this->assertSame(['example/app', 'example/lib', 'example/other', 'example/twin'], array_column($this->rows($report, 'components'), 'package'));
        $this->assertSame(
            ['App\\Service', 'Lib\\Contract', 'Lib\\Twin', 'Lib\\User', 'Shared\\Extra', 'Shared\\Twin', 'Shared\\TWIN'],
            array_column($this->rows($report, 'symbols'), 'name'),
        );
        $this->assertSame(
            [
                ['Lib\\User', 'App\\Service', 'cross-component', 'example/app'],
                ['App\\Service', 'Lib\\Contract', 'cross-component', 'example/lib'],
                ['App\\Service', 'Shared\\Twin', 'ambiguous', null],
                ['App\\Service', 'Nowhere\\Thing', 'unresolved', null],
                ['App\\Service', 'Lib\\Contract', 'cross-component', 'example/lib'],
            ],
            array_map(
                static fn(array $dependency): array => [$dependency['reference']['from'], $dependency['reference']['to'], $dependency['status'], $dependency['target']['package'] ?? null],
                $this->rows($report, 'dependencies'),
            ),
        );
        $this->assertSame([
            'nodes' => [
                ['package' => 'example/app', 'incoming' => 1, 'outgoing' => 1],
                ['package' => 'example/lib', 'incoming' => 1, 'outgoing' => 1],
                ['package' => 'example/other', 'incoming' => 0, 'outgoing' => 0],
                ['package' => 'example/twin', 'incoming' => 0, 'outgoing' => 0],
            ],
            'edges' => [
                ['from' => 'example/app', 'to' => 'example/lib', 'references' => 2],
                ['from' => 'example/lib', 'to' => 'example/app', 'references' => 1],
            ],
            'cycles' => [['example/app', 'example/lib']],
        ], $report['componentGraph']);
    }

    #[Test]
    public function refusesArtifactsItCannotAdmit(): void
    {
        $app = $this->component('example/app', '<?php namespace App; class Service {}');
        $federation = new DocumentationKnowledgeFederation();

        $report = FederationRecord::fields($federation->build([$app, '{', $app]));
        $this->assertFalse($report['passed']);
        $this->assertSame(['Artifact 2: not admitted.', 'Invalid JSON.', 'Duplicate component: example/app'], $report['issues']);
        $this->assertCount(1, $this->rows($report, 'components'));

        $report = FederationRecord::fields($federation->build([$app], true));
        $this->assertTrue($report['publicationRequired']);
        $this->assertFalse($report['passed']);
        $this->assertSame(['Artifact 1: not admitted.'], $report['issues']);
        $this->assertSame([], $report['components']);

        $report = FederationRecord::fields($federation->build([]));
        $this->assertFalse($report['passed']);
        $this->assertSame([], $report['issues']);
    }

    private function component(string $package, string $source): string
    {
        $directory = 'components/' . basename($package);
        $this->write($directory . '/composer.json', json_encode(['name' => $package, 'require' => ['php' => '^8.4']], JSON_THROW_ON_ERROR));
        $this->write($directory . '/README.md', "# Component\n");
        $this->write($directory . '/LICENSE', 'MIT');
        $this->write($directory . '/src/Source.php', $source);

        return $this->encode(KnowledgeExportRecord::fields(new DocumentationKnowledgeExport()->build($this->root . '/' . $directory)));
    }

    /**
     * @param array<string, mixed> $report
     * @return list<array<array-key, mixed>>
     */
    private function rows(array $report, string $key): array
    {
        $rows = $report[$key];
        $this->assertIsArray($rows);
        $this->assertTrue(array_is_list($rows));
        foreach ($rows as $row) {
            $this->assertIsArray($row);
        }

        /** @var list<array<array-key, mixed>> $rows */
        return $rows;
    }
}
