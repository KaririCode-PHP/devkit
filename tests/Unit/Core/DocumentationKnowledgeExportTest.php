<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationKnowledgeExport;
use KaririCode\Devkit\Core\ProcessExecutor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationKnowledgeExport::class)]
final class DocumentationKnowledgeExportTest extends DocumentationProjectTestCase
{
    private const array SECTIONS = ['inventory', 'declarations', 'architecture', 'traceability', 'examples', 'lint', 'references'];

    #[Test]
    public function sealsEachSectionWithItsDigestWithoutProvenanceByDefault(): void
    {
        $this->write('src/Service.php', '<?php namespace Example; class Service {}');

        $export = new DocumentationKnowledgeExport()->build($this->root);

        $this->assertSame('1.0', $export['schemaVersion']);
        $this->assertSame(['name' => 'example/library', 'php' => '^8.4'], $export['package']);
        $this->assertNull($export['revision']);
        $this->assertFalse($export['provenanceRequested']);
        $this->assertSame(4, $export['sourceCount']);
        $this->assertIsArray($export['sections']);
        $this->assertSame(self::SECTIONS, array_keys($export['sections']));
        $this->assertSame($this->digest($export['sections']['inventory']), $export['inventorySha256']);
        $this->assertSame($this->digest($export['sections']), $export['sectionsSha256']);
        $this->assertSame($this->manifest($export['sections']), $export['manifest']);
        $this->assertTrue($export['passed']);
        $this->assertSame([], $export['issues']);
    }

    #[Test]
    public function reportsTheIssuesOfEachGateUnderItsSection(): void
    {
        unlink($this->root . '/LICENSE');
        $this->write('README.md', "# Example\n\nSee [the guide](docs/missing.md).\n");

        $export = new DocumentationKnowledgeExport()->build($this->root);

        $this->assertFalse($export['passed']);
        $this->assertSame([
            'inventory: Missing required source: LICENSE',
            'lint: README.md:3: missing or external local link: docs/missing.md',
        ], $export['issues']);
    }

    #[Test]
    public function bindsTheExportToTheRevisionAndTheReleaseTagItVerifies(): void
    {
        $this->commit('v1.2.3');
        $revision = $this->head();

        $export = new DocumentationKnowledgeExport()->build($this->root, releaseTag: 'v1.2.3');

        $this->assertTrue($export['provenanceRequested']);
        $this->assertSame($revision, $export['revision']);
        $this->assertIsArray($export['sections']);
        $this->assertSame([...self::SECTIONS, 'provenance', 'release'], array_keys($export['sections']));
        $this->assertSame(['schemaVersion' => '1.0', 'tag' => 'v1.2.3', 'revision' => $revision, 'issues' => []], $export['sections']['release']);
        $this->assertSame($this->manifest($export['sections']), $export['manifest']);
        $this->assertTrue($export['passed']);
        $this->assertSame([], $export['issues']);
    }

    #[Test]
    public function reportsAReleaseTagThatDoesNotNameTheRevision(): void
    {
        $this->commit('v1.0.0');

        $export = new DocumentationKnowledgeExport()->build($this->root, true, 'v2.0.0');

        $this->assertIsArray($export['sections']);
        $this->assertSame(['Local release tag does not resolve to the inspected revision: v2.0.0'], $export['sections']['release']['issues'] ?? null);
        $this->assertFalse($export['passed']);
        $this->assertSame(['release: Local release tag does not resolve to the inspected revision: v2.0.0'], $export['issues']);
    }

    #[Test]
    public function reportsTheProvenanceIssuesOfASourceTreeThatDiffersFromTheRevision(): void
    {
        $this->commit('v1.0.0');
        $this->write('README.md', "# Changed\n");

        $export = new DocumentationKnowledgeExport()->build($this->root, true);

        $this->assertSame($this->head(), $export['revision']);
        $this->assertFalse($export['passed']);
        $this->assertSame(['provenance: Source does not match revision: README.md'], $export['issues']);
    }

    private function head(): string
    {
        return trim(new ProcessExecutor($this->root)->execute('git', ['git', 'rev-parse', 'HEAD'], false)->stdout);
    }

    /**
     * @param array<array-key, mixed> $sections
     * @return list<array{name: array-key, schemaVersion: mixed, sha256: string}>
     */
    private function manifest(array $sections): array
    {
        $manifest = [];
        foreach ($sections as $name => $section) {
            $this->assertIsArray($section);
            $manifest[] = ['name' => $name, 'schemaVersion' => $section['schemaVersion'], 'sha256' => $this->digest($section)];
        }

        return $manifest;
    }

    private function digest(mixed $value): string
    {
        return hash('sha256', json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
