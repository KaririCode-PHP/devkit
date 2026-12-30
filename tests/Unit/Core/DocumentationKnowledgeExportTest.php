<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use InvalidArgumentException;
use KaririCode\Devkit\Core\DocumentationArchitecture;
use KaririCode\Devkit\Core\DocumentationInventory;
use KaririCode\Devkit\Core\DocumentationKnowledgeExport;
use KaririCode\Devkit\Core\DocumentationLint;
use KaririCode\Devkit\Core\DocumentationQuality;
use KaririCode\Devkit\Core\DocumentationReferences;
use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Core\DocumentationTraceability;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Documentation\AnchorRecord;
use KaririCode\Devkit\Documentation\ArchitectureRecord;
use KaririCode\Devkit\Documentation\DeclarationsRecord;
use KaririCode\Devkit\Documentation\ExampleVerificationRecord;
use KaririCode\Devkit\Documentation\InventoryRecord;
use KaririCode\Devkit\Documentation\KnowledgeExport;
use KaririCode\Devkit\Documentation\KnowledgeExportRecord;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\LintRecord;
use KaririCode\Devkit\Documentation\ReleaseTag;
use KaririCode\Devkit\Documentation\TraceabilityRecord;
use KaririCode\Devkit\Exception\InvalidDocumentationReleaseTagException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

#[CoversClass(DocumentationKnowledgeExport::class)]
#[CoversClass(KnowledgeExport::class)]
#[CoversClass(KnowledgeExportRecord::class)]
#[CoversClass(ReleaseTag::class)]
#[CoversClass(KnowledgeSection::class)]
#[CoversClass(InvalidDocumentationReleaseTagException::class)]
final class DocumentationKnowledgeExportTest extends DocumentationProjectTestCase
{
    private const array SECTIONS = ['inventory', 'declarations', 'architecture', 'traceability', 'examples', 'lint', 'references'];

    #[Test]
    public function sealsEachSectionWithItsDigestWithoutProvenanceByDefault(): void
    {
        $this->write('src/Service.php', '<?php namespace Example; class Service {}');

        $export = KnowledgeExportRecord::fields(new DocumentationKnowledgeExport()->build($this->root));

        $sections = $this->sections();
        $this->assertSame([
            'schemaVersion' => '1.0',
            'package' => ['name' => 'example/library', 'php' => '^8.4'],
            'revision' => null,
            'provenanceRequested' => false,
            'sourceCount' => 4,
            'inventorySha256' => $this->digest($sections['inventory']),
            'sectionsSha256' => $this->digest($sections),
            'manifest' => $this->manifest($sections),
            'sections' => $sections,
            'passed' => true,
            'issues' => [],
        ], $export);
    }

    #[Test]
    public function reportsTheIssuesOfEachGateUnderItsSection(): void
    {
        unlink($this->root . '/LICENSE');
        $this->write('README.md', "# Example\n\nSee [the guide](docs/missing.md).\n");

        $export = KnowledgeExportRecord::fields(new DocumentationKnowledgeExport()->build($this->root));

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

        $export = KnowledgeExportRecord::fields(new DocumentationKnowledgeExport()->build($this->root, releaseTag: 'v1.2.3'));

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

        $export = KnowledgeExportRecord::fields(new DocumentationKnowledgeExport()->build($this->root, true, 'v2.0.0'));

        $this->assertIsArray($export['sections']);
        $this->assertSame(['Local release tag does not resolve to the inspected revision: v2.0.0'], $export['sections']['release']['issues'] ?? null);
        $this->assertFalse($export['passed']);
        $this->assertSame(['release: Local release tag does not resolve to the inspected revision: v2.0.0'], $export['issues']);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesATagThatIsNoVersionOnceTheProvenanceIsKnown(): void
    {
        $export = new DocumentationKnowledgeExport();
        $refusals = [];
        foreach (['outside a repository' => false, 'in a repository' => true] as $place => $repository) {
            if ($repository) {
                $this->commit('v1.0.0');
            }

            try {
                $export->build($this->root, releaseTag: 'latest');
            } catch (InvalidArgumentException|RuntimeException $exception) {
                $refusals[$place] = $exception->getMessage();
            }
        }

        $this->assertSame(['outside a repository' => 'Git provenance command failed.', 'in a repository' => 'Expected a version tag such as v1.2.3.'], $refusals);
    }

    #[Test]
    public function reportsTheProvenanceIssuesOfASourceTreeThatDiffersFromTheRevision(): void
    {
        $this->commit('v1.0.0');
        $this->write('README.md', "# Changed\n");

        $export = KnowledgeExportRecord::fields(new DocumentationKnowledgeExport()->build($this->root, true));

        $this->assertSame($this->head(), $export['revision']);
        $this->assertFalse($export['passed']);
        $this->assertSame(['provenance: Source does not match revision: README.md'], $export['issues']);
    }

    /**
     * What each service reports of the project, as its own command publishes it.
     *
     * @return array<string, array<string, mixed>>
     */
    private function sections(): array
    {
        $declarations = new DocumentationSymbols()->extract($this->root);

        return [
            'inventory' => InventoryRecord::fields(new DocumentationInventory()->discover($this->root)),
            'declarations' => DeclarationsRecord::fields($declarations),
            'architecture' => ArchitectureRecord::fields(new DocumentationArchitecture()->build($declarations->symbols)),
            'traceability' => TraceabilityRecord::fields(new DocumentationTraceability()->build($this->root)),
            'examples' => ExampleVerificationRecord::fields(new DocumentationQuality()->verifyExamples($this->root)),
            'lint' => LintRecord::fields(new DocumentationLint()->check($this->root)),
            'references' => AnchorRecord::fields(new DocumentationReferences()->check($this->root)),
        ];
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
