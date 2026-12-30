<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationKnowledgeIntegrity;
use KaririCode\Devkit\Core\DocumentationPortalCatalog;
use KaririCode\Devkit\Core\DocumentationPortalComponent;
use KaririCode\Devkit\Core\DocumentationPortalPage;
use KaririCode\Devkit\Documentation\AdmittedExport;
use KaririCode\Devkit\Documentation\ExportedInventoryProblem;
use KaririCode\Devkit\Documentation\Locale;
use KaririCode\Devkit\Documentation\PackageName;
use KaririCode\Devkit\Documentation\PortalCatalog;
use KaririCode\Devkit\Documentation\PortalCatalogRecord;
use KaririCode\Devkit\Documentation\PortalComponent;
use KaririCode\Devkit\Documentation\PortalPageKind;
use KaririCode\Devkit\Documentation\PortalRoute;
use KaririCode\Devkit\Documentation\PortalRouteRecord;
use KaririCode\Devkit\ValueObject\GitRevision;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationPortalCatalog::class)]
#[CoversClass(DocumentationPortalComponent::class)]
#[CoversClass(DocumentationPortalPage::class)]
#[CoversClass(DocumentationKnowledgeIntegrity::class)]
#[CoversClass(AdmittedExport::class)]
#[CoversClass(PortalCatalog::class)]
#[CoversClass(PortalCatalogRecord::class)]
#[CoversClass(PortalComponent::class)]
#[CoversClass(PortalPageKind::class)]
#[CoversClass(PortalRoute::class)]
#[CoversClass(PortalRouteRecord::class)]
#[CoversClass(PackageName::class)]
#[CoversClass(Locale::class)]
#[CoversClass(ExportedInventoryProblem::class)]
final class DocumentationPortalCatalogTest extends DocumentationProjectTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->write('README.pt-br.md', "# Exemplo\n");
        $this->write('CHANGELOG.md', "# Changes\n");
        $this->write('docs/guide.en.md', "# Guide\n");
        $this->write('docs/GUIDE.PT-BR.MD', "# Guia\n");
        $this->write('docs/notes.md', "# Notes\n");
        $this->write('docs/adr/ADR-001.md', "# Decision\n");
        $this->write('docs/spec/SPEC.md', "# Specification\n");
        $this->write('docs/quality/report.md', "# Report\n");
        $this->write('docs/data.json', '{}');
        $this->write('examples/usage.md', "# Usage\n");
        $this->write('src/Service.php', "<?php\n\nnamespace Example;\n\n/** @api */\nclass Service {}\n\nclass Candidate {}\n\n/** @internal */\nclass Hidden {}\n");
        $this->write('src/First.php', "<?php\n\nnamespace Example;\n\nclass Twin {}\n");
        $this->write('src/Second.php', "<?php\n\nnamespace Example;\n\nclass TWIN {}\n");
    }

    #[Test]
    public function routesTheDocumentsAndPublicApiOfAnAdmittedExport(): void
    {
        $bytes = $this->encode($this->export());
        $catalog = PortalCatalogRecord::fields(new DocumentationPortalCatalog()->build([$bytes], false));

        $digest = hash('sha256', $bytes);
        $version = 'snapshot-' . $digest;
        $prefix = '/components/example/library/' . $version;
        $expected = [
            $this->route($version, $prefix . '/', 'overview', 'example/library'),
            $this->route($version, $prefix . '/api/', 'api', 'Api'),
            $this->route($version, $prefix . '/architecture/', 'architecture', 'Architecture'),
            $this->route($version, $prefix . '/traceability/', 'traceability', 'Traceability'),
            $this->route($version, $prefix . '/evidence/', 'evidence', 'Evidence'),
            $this->document($version, $prefix, 'README.md', 'overview', 'en'),
            $this->document($version, $prefix, 'README.pt-br.md', 'translation', 'pt-BR'),
            $this->document($version, $prefix, 'docs/GUIDE.PT-BR.MD', 'document', 'pt-BR'),
            $this->document($version, $prefix, 'docs/adr/ADR-001.md', 'decision', null),
            $this->document($version, $prefix, 'docs/guide.en.md', 'document', 'en'),
            $this->document($version, $prefix, 'docs/notes.md', 'document', null),
            $this->document($version, $prefix, 'docs/spec/SPEC.md', 'specification', null),
            $this->api($version, $prefix, 'Example\\Service', 'explicit-api', 6),
            $this->api($version, $prefix, 'Example\\Candidate', 'candidate', 8),
        ];
        usort($expected, static fn(array $left, array $right): int => strcmp($left['path'], $right['path']));
        $this->assertSame([
            'schemaVersion' => '1.0',
            'publicationRequired' => false,
            'components' => [['package' => 'example/library', 'version' => $version, 'revision' => null, 'tag' => null, 'artifactSha256' => $digest, 'route' => $prefix . '/']],
            'routes' => $expected,
            'search' => array_map(static fn(array $route): array => ['path' => $route['path'], 'title' => $route['title'], 'kind' => $route['kind'], 'package' => $route['package'], 'version' => $route['version']], $expected),
            'passed' => true,
            'issues' => [],
        ], $catalog);
    }

    #[Test]
    public function routesOnlyTheSurfacesThatNameOneOwnerAsApi(): void
    {
        $export = $this->export();
        $surfaces = self::listAt($export, ['sections', 'declarations', 'apiSurfaces']);
        $byName = array_column($surfaces, null, 'name');
        $candidate = $byName['Example\\Candidate'];
        $this->assertIsArray($candidate);
        $surfaces = [
            ...$surfaces,
            ['name' => 'EXAMPLE\\SERVICE', 'items' => [['kind' => 'class', 'name' => 'Example\\Service', 'line' => 6, 'status' => 'candidate']]],
            ['name' => 'Example\\Hidden', 'items' => [['kind' => 'class', 'name' => 'Example\\Hidden', 'line' => 11, 'status' => 'candidate']]],
            ['name' => 'Example\\Candidate', 'items' => [['kind' => 'class', 'name' => 'Example\\Service', 'line' => 8, 'status' => 'candidate']]],
            ['name' => 'Example\\Candidate', 'items' => [['kind' => 'class', 'name' => 'Example\\Candidate', 'line' => 8, 'status' => 'documented']]],
            ['name' => 'Example\\Candidate', 'items' => 'none'],
            ['name' => 'Example\\Candidate', 'items' => []],
            ['name' => 7, 'items' => $candidate['items']],
            ['items' => $candidate['items']],
            'Example\\Candidate',
        ];
        $bytes = $this->encode($this->reseal(self::with($export, ['sections', 'declarations', 'apiSurfaces'], $surfaces)));
        $catalog = new DocumentationPortalCatalog()->build([$bytes], false);

        $version = 'snapshot-' . hash('sha256', $bytes);
        $prefix = '/components/example/library/' . $version;
        $duplicate = $this->api($version, $prefix, 'EXAMPLE\\SERVICE', 'candidate', 6);
        $this->assertSame([
            $this->api($version, $prefix, 'Example\\Candidate', 'candidate', 8),
            $this->api($version, $prefix, 'Example\\Service', 'explicit-api', 6),
            $duplicate,
        ], $this->declarations($catalog));
        $this->assertSame(['Duplicate portal route: ' . $duplicate['path']], $catalog->issues);
        $this->assertFalse($catalog->passed);

        $bytes = $this->encode($this->reseal(self::without($export, ['sections', 'declarations', 'apiSurfaces'])));
        $catalog = new DocumentationPortalCatalog()->build([$bytes], false);
        $this->assertSame([], $this->declarations($catalog));
        $this->assertCount(12, $catalog->routes);
        $this->assertTrue($catalog->passed);
    }

    #[Test]
    public function refusesArtifactsItCannotAdmit(): void
    {
        $preview = $this->encode($this->export());
        $catalog = new DocumentationPortalCatalog();

        $refused = $catalog->build(['{', $preview, $preview], false);
        $this->assertSame(['Artifact 1: not admitted.', 'Invalid JSON.', 'Duplicate component: example/library'], $refused->issues);
        $this->assertSame(['example/library'], array_map(static fn(PortalComponent $component): string => $component->export->package->name, $refused->components));
        $this->assertCount(14, $refused->routes);
        $this->assertFalse($refused->passed);

        $publication = $catalog->build([$preview]);
        $this->assertTrue($publication->publicationRequired);
        $this->assertSame(['Artifact 1: not admitted.'], $publication->issues);
        $this->assertSame([], $publication->components);
        $this->assertSame([], $publication->routes);
        $this->assertFalse($publication->passed);

        $empty = $catalog->build([], false);
        $this->assertSame([], $empty->issues);
        $this->assertSame([], $empty->routes);
        $this->assertFalse($empty->passed);
    }

    #[Test]
    public function versionsAReleasedExportByItsTag(): void
    {
        $this->commit('v1.2.3');
        $bytes = $this->encode($this->export(true, 'v1.2.3'));
        $catalog = new DocumentationPortalCatalog()->build([$bytes]);

        $this->assertSame([], $catalog->issues);
        $this->assertSame('v1.2.3', $catalog->components[0]->version);
        $this->assertSame('/components/example/library/v1.2.3/', $catalog->components[0]->route);
        $this->assertSame('v1.2.3', $catalog->components[0]->export->tag?->name);
        $this->assertInstanceOf(GitRevision::class, $catalog->components[0]->export->revision);
        $this->assertSame(['v1.2.3'], array_values(array_unique(array_column($catalog->routes, 'version'))));
    }

    #[Test]
    public function ordersTheComponentsByPackageAndVersionsEachByItsRevisionWithoutATag(): void
    {
        $this->commit('v1.2.3');
        $export = $this->export(true);
        $revision = $export['revision'];
        $this->assertIsString($revision);
        $other = $this->reseal(self::with($export, ['sections', 'inventory', 'package', 'name'], 'another/library'));

        $catalog = new DocumentationPortalCatalog()->build([$this->encode($export), $this->encode($other)], false);

        $this->assertSame([], $catalog->issues);
        $this->assertSame([
            '/components/another/library/' . $revision . '/',
            '/components/example/library/' . $revision . '/',
        ], array_map(static fn(PortalComponent $component): string => $component->route, $catalog->components));
    }

    /**
     * The routes of declarations, as the document has them.
     *
     * @return list<array<string, mixed>>
     */
    private function declarations(PortalCatalog $catalog): array
    {
        return array_map(PortalRouteRecord::fields(...), array_values(array_filter($catalog->routes, static fn(PortalRoute $route): bool => $route->kind->isDeclaration())));
    }

    /** @return array{path: string, package: string, version: string, kind: string, title: string, source: ?string, sha256: ?string, line: ?int, locale: ?string} */
    private function route(string $version, string $path, string $kind, string $title): array
    {
        return ['path' => $path, 'package' => 'example/library', 'version' => $version, 'kind' => $kind, 'title' => $title, 'source' => null, 'sha256' => null, 'line' => null, 'locale' => null];
    }

    /** @return array{path: string, package: string, version: string, kind: string, title: string, source: ?string, sha256: ?string, line: ?int, locale: ?string} */
    private function document(string $version, string $prefix, string $path, string $role, ?string $locale): array
    {
        return [...$this->route($version, $prefix . '/documents/' . hash('sha256', $path) . '/', $role, $path), 'source' => $path, 'sha256' => hash_file('sha256', $this->root . '/' . $path), 'locale' => $locale];
    }

    /** @return array{path: string, package: string, version: string, kind: string, title: string, source: ?string, sha256: ?string, line: ?int, locale: ?string} */
    private function api(string $version, string $prefix, string $name, string $status, int $line): array
    {
        return [...$this->route($version, $prefix . '/api/' . hash('sha256', strtolower($name)) . '/', 'api-' . $status, $name), 'source' => 'src/Service.php', 'sha256' => hash_file('sha256', $this->root . '/src/Service.php'), 'line' => $line];
    }
}
