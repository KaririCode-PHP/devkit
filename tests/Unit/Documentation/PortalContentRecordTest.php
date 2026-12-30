<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\AdmittedExport;
use KaririCode\Devkit\Documentation\ApiMember;
use KaririCode\Devkit\Documentation\ApiReference;
use KaririCode\Devkit\Documentation\ApiStatus;
use KaririCode\Devkit\Documentation\EvidenceIndex;
use KaririCode\Devkit\Documentation\HydratedPage;
use KaririCode\Devkit\Documentation\Inventory;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\Locale;
use KaririCode\Devkit\Documentation\MarkdownText;
use KaririCode\Devkit\Documentation\Package;
use KaririCode\Devkit\Documentation\PageFormat;
use KaririCode\Devkit\Documentation\PortalAsset;
use KaririCode\Devkit\Documentation\PortalCatalog;
use KaririCode\Devkit\Documentation\PortalCatalogRecord;
use KaririCode\Devkit\Documentation\PortalComponent;
use KaririCode\Devkit\Documentation\PortalContent;
use KaririCode\Devkit\Documentation\PortalContentRecord;
use KaririCode\Devkit\Documentation\PortalPageKind;
use KaririCode\Devkit\Documentation\PortalRoute;
use KaririCode\Devkit\Documentation\PortalRouteRecord;
use KaririCode\Devkit\Documentation\RasterFormat;
use KaririCode\Devkit\Documentation\ReleaseTag;
use KaririCode\Devkit\Documentation\SectionReport;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\PackageName;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApiMember::class)]
#[CoversClass(ApiReference::class)]
#[CoversClass(EvidenceIndex::class)]
#[CoversClass(HydratedPage::class)]
#[CoversClass(MarkdownText::class)]
#[CoversClass(PortalAsset::class)]
#[CoversClass(PortalCatalog::class)]
#[CoversClass(PortalCatalogRecord::class)]
#[CoversClass(PortalComponent::class)]
#[CoversClass(PortalContent::class)]
#[CoversClass(PortalContentRecord::class)]
#[CoversClass(PortalRoute::class)]
#[CoversClass(PortalRouteRecord::class)]
#[CoversClass(SectionReport::class)]
#[CoversClass(AdmittedExport::class)]
#[CoversClass(Inventory::class)]
#[CoversClass(Package::class)]
#[CoversClass(PortalPageKind::class)]
#[CoversClass(RasterFormat::class)]
#[CoversClass(Source::class)]
#[CoversClass(PackageName::class)]
#[CoversClass(ReleaseTag::class)]
#[CoversClass(PageFormat::class)]
final class PortalContentRecordTest extends TestCase
{
    #[Test]
    public function encodesTheDocumentOfThePortalContent(): void
    {
        $digest = str_repeat('a', 64);
        $sha256 = Sha256::from($digest);
        $package = $this->package();
        $overview = new PortalRoute('/a/', $package, 'v1.0.0', PortalPageKind::Overview, 'example/library');
        $guide = new PortalRoute('/b/', $package, 'v1.0.0', PortalPageKind::Document, 'docs/guide.md', 'docs/guide.md', $sha256, locale: Locale::English);
        $service = new PortalRoute('/c/', $package, 'v1.0.0', PortalPageKind::ApiCandidate, 'Example\Service', 'src/Service.php', $sha256, 7);
        $catalog = new PortalCatalog(true, [new PortalComponent(new AdmittedExport($package, '{}', GitRevision::from(str_repeat('b', 40)), ReleaseTag::tryFrom('v1.0.0')), 'v1.0.0', '/a/')], [$overview, $guide, $service], []);
        $inventory = new Inventory(new Package('example/library', '^8.4'), [
            new Source('docs/guide.md', SourceRole::Document, $sha256),
            new Source('docs/quality/report.json', SourceRole::Evidence, $sha256),
        ], []);
        $content = new PortalContent($catalog, [], [
            new HydratedPage($overview, null),
            new HydratedPage($guide, new MarkdownText("# Guide\n")),
            new HydratedPage($service, new ApiReference('Example\Service', 'class', '/** @api */', ['extends' => []], [new ApiMember('run', 'method', 9, ApiStatus::Candidate, 'function run(): void', null)], [new ApiMember('name', 'property', 8, ApiStatus::ExplicitApi, 'string', '/** Name. */')])),
            new HydratedPage($overview, new SectionReport(KnowledgeSection::Architecture, ['nodes' => []])),
            new HydratedPage($overview, new EvidenceIndex($inventory)),
        ], [new PortalAsset(new Source('docs/assets/photo.jpeg', SourceRole::Asset, $sha256), RasterFormat::Jpeg, 'bytes')]);

        $fields = PortalContentRecord::fields($content);

        $route = static fn(string $path, string $kind, string $title): array => ['path' => $path, 'package' => 'example/library', 'version' => 'v1.0.0', 'kind' => $kind, 'title' => $title, 'source' => null, 'sha256' => null, 'line' => null, 'locale' => null];
        $overview = $route('/a/', 'overview', 'example/library');
        $guide = [...$route('/b/', 'document', 'docs/guide.md'), 'source' => 'docs/guide.md', 'sha256' => $digest, 'locale' => 'en'];
        $service = [...$route('/c/', 'api-candidate', 'Example\Service'), 'source' => 'src/Service.php', 'sha256' => $digest, 'line' => 7];
        $this->assertSame([
            'schemaVersion' => '1.0',
            'catalog' => [
                'schemaVersion' => '1.0',
                'publicationRequired' => true,
                'components' => [['package' => 'example/library', 'version' => 'v1.0.0', 'revision' => str_repeat('b', 40), 'tag' => 'v1.0.0', 'artifactSha256' => hash('sha256', '{}'), 'route' => '/a/']],
                'routes' => [$overview, $guide, $service],
                'search' => [
                    ['path' => '/a/', 'title' => 'example/library', 'kind' => 'overview', 'package' => 'example/library', 'version' => 'v1.0.0'],
                    ['path' => '/b/', 'title' => 'docs/guide.md', 'kind' => 'document', 'package' => 'example/library', 'version' => 'v1.0.0'],
                    ['path' => '/c/', 'title' => 'Example\Service', 'kind' => 'api-candidate', 'package' => 'example/library', 'version' => 'v1.0.0'],
                ],
                'passed' => true,
                'issues' => [],
            ],
            'pages' => [
                ['route' => $overview, 'content' => ['format' => 'navigation']],
                ['route' => $guide, 'content' => ['format' => 'markdown', 'text' => "# Guide\n"]],
                ['route' => $service, 'content' => [
                    'format' => 'api-reference',
                    'name' => 'Example\Service',
                    'kind' => 'class',
                    'phpDoc' => '/** @api */',
                    'relationships' => ['extends' => []],
                    'methods' => [['name' => 'run', 'kind' => 'method', 'line' => 9, 'status' => 'candidate', 'signature' => 'function run(): void', 'phpDoc' => null]],
                    'members' => [['name' => 'name', 'kind' => 'property', 'line' => 8, 'status' => 'explicit-api', 'signature' => 'string', 'phpDoc' => '/** Name. */']],
                ]],
                ['route' => $overview, 'content' => ['format' => 'architecture', 'report' => ['nodes' => []]]],
                ['route' => $overview, 'content' => ['format' => 'evidence-index', 'sources' => [['path' => 'docs/quality/report.json', 'sha256' => $digest]]]],
            ],
            'assets' => [['path' => 'docs/assets/photo.jpeg', 'sha256' => $digest, 'extension' => 'jpg', 'base64' => 'Ynl0ZXM=']],
            'passed' => true,
            'issues' => [],
        ], $fields);
    }

    #[Test]
    public function aPortalWithAnIssueHasNoPagesAndNoAssets(): void
    {
        $route = new PortalRoute('/a/', $this->package(), 'v1.0.0', PortalPageKind::Overview, 'example/library');
        $catalog = new PortalCatalog(false, [new PortalComponent(new AdmittedExport($this->package(), '{}'), 'v1.0.0', '/a/')], [$route], []);
        $pages = [new HydratedPage($route, null)];
        $assets = [new PortalAsset(new Source('docs/chart.png', SourceRole::Asset, Sha256::of('bytes')), RasterFormat::Png, 'bytes')];

        $content = new PortalContent($catalog, ['Source inventory changed during portal hydration.'], $pages, $assets);
        $this->assertSame([], $content->pages);
        $this->assertSame([], $content->assets);
        $this->assertFalse($content->passed);

        $content = new PortalContent($catalog, [], $pages, $assets);
        $this->assertSame($pages, $content->pages);
        $this->assertSame($assets, $content->assets);
        $this->assertTrue($content->passed);

        $this->assertFalse(new PortalContent(new PortalCatalog(false, [], [], []), [])->passed, 'A catalog that did not pass has no content to publish.');
    }

    private function package(): PackageName
    {
        $package = PackageName::tryFrom('example/library');
        $this->assertInstanceOf(PackageName::class, $package);

        return $package;
    }
}
