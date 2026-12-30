<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationPortalContent;
use KaririCode\Devkit\Documentation\ApiMember;
use KaririCode\Devkit\Documentation\ApiReference;
use KaririCode\Devkit\Documentation\EvidenceIndex;
use KaririCode\Devkit\Documentation\HydratedPage;
use KaririCode\Devkit\Documentation\MarkdownText;
use KaririCode\Devkit\Documentation\PageFormat;
use KaririCode\Devkit\Documentation\PortalContent;
use KaririCode\Devkit\Documentation\PortalContentRecord;
use KaririCode\Devkit\Documentation\PortalPageKind;
use KaririCode\Devkit\Documentation\SectionReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationPortalContent::class)]
#[CoversClass(ApiMember::class)]
#[CoversClass(ApiReference::class)]
#[CoversClass(EvidenceIndex::class)]
#[CoversClass(HydratedPage::class)]
#[CoversClass(MarkdownText::class)]
#[CoversClass(PortalContent::class)]
#[CoversClass(PortalContentRecord::class)]
#[CoversClass(PortalPageKind::class)]
#[CoversClass(SectionReport::class)]
#[CoversClass(PageFormat::class)]
final class DocumentationPortalContentTest extends DocumentationProjectTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->write('docs/quality/report.json', '{"private": "payload"}');
        $this->write('src/Service.php', <<<'PHP'
            <?php

            namespace Example;

            /** @api */
            class Service
            {
                public const string NAME = 'service';
                protected const int LIMIT = 3;
                /** The current name. */
                public string $name = '';
                public readonly int $count;
                protected string $hidden = '';
                private string $secret = '';
                /** @internal */
                public string $internal = '';
                public static ?Service $instance = null;

                /** Run the service. */
                public function run(int $value): string
                {
                    return '';
                }

                /** @internal */
                public function internal(): void {}

                protected function guarded(): void {}

                private function secret(): void {}

                public static function create(): self
                {
                    return new self();
                }
            }

            interface Contract
            {
                public function handle(): void;
            }

            enum Mode: string
            {
                case On = 'on';
                case Off = 'off';
                public const DEFAULT = self::On;
            }
            PHP);
    }

    #[Test]
    public function projectsEachRouteOfAnAdmittedExport(): void
    {
        $export = $this->export();
        $content = PortalContentRecord::fields(new DocumentationPortalContent()->build($this->root, $this->encode($export), false));

        $this->assertTrue($content['passed']);
        $this->assertSame([], $content['issues']);
        $this->assertSame([], $content['assets']);
        $this->assertSame(array_column($content['catalog']['routes'], 'path'), array_column(array_column($content['pages'], 'route'), 'path'));
        $pages = $this->pages($content);
        $sections = $export['sections'];
        $this->assertIsArray($sections);
        $this->assertSame(['format' => 'navigation'], $pages['example/library']);
        $this->assertSame(['format' => 'navigation'], $pages['Api']);
        $this->assertSame(['format' => 'markdown', 'text' => "# Example\n"], $pages['README.md']);
        $this->assertSame(['format' => 'architecture', 'report' => $sections['architecture']], $pages['Architecture']);
        $this->assertSame(['format' => 'traceability', 'report' => $sections['traceability']], $pages['Traceability']);
        $this->assertSame(['format' => 'evidence-index', 'sources' => [['path' => 'docs/quality/report.json', 'sha256' => hash_file('sha256', $this->root . '/docs/quality/report.json')]]], $pages['Evidence']);
        $this->assertSame([
            'format' => 'api-reference',
            'name' => 'Example\\Service',
            'kind' => 'class',
            'phpDoc' => '/** @api */',
            'relationships' => ['extends' => [], 'implements' => [], 'traitUses' => []],
            'methods' => [
                ['name' => 'run', 'kind' => 'method', 'line' => 20, 'status' => 'candidate', 'signature' => 'function run(int $value): string', 'phpDoc' => '/** Run the service. */'],
                ['name' => 'create', 'kind' => 'method', 'line' => 32, 'status' => 'candidate', 'signature' => 'function create(): self', 'phpDoc' => null],
            ],
            'members' => [
                ['name' => 'NAME', 'kind' => 'constant', 'line' => 8, 'status' => 'candidate', 'signature' => 'string', 'phpDoc' => null],
                ['name' => 'name', 'kind' => 'property', 'line' => 11, 'status' => 'candidate', 'signature' => 'string', 'phpDoc' => '/** The current name. */'],
                ['name' => 'count', 'kind' => 'property', 'line' => 12, 'status' => 'candidate', 'signature' => 'int', 'phpDoc' => null],
                ['name' => 'instance', 'kind' => 'property', 'line' => 17, 'status' => 'candidate', 'signature' => '?Service', 'phpDoc' => null],
            ],
        ], $pages['Example\\Service']);
        $this->assertSame([['name' => 'handle', 'kind' => 'method', 'line' => 40, 'status' => 'candidate', 'signature' => 'function handle(): void', 'phpDoc' => null]], $pages['Example\\Contract']['methods']);
        $this->assertSame([], $pages['Example\\Contract']['members']);
        $this->assertSame([
            ['name' => 'On', 'kind' => 'enum-case', 'line' => 45, 'status' => 'candidate', 'signature' => null, 'phpDoc' => null],
            ['name' => 'Off', 'kind' => 'enum-case', 'line' => 46, 'status' => 'candidate', 'signature' => null, 'phpDoc' => null],
            ['name' => 'DEFAULT', 'kind' => 'constant', 'line' => 47, 'status' => 'candidate', 'signature' => null, 'phpDoc' => null],
        ], $pages['Example\\Mode']['members']);
    }

    #[Test]
    public function listsOnlyThePublicMembersThatTheSurfaceListsAsApi(): void
    {
        $export = $this->export();
        $symbols = self::listAt($export, ['sections', 'declarations', 'symbols']);
        $surfaces = self::listAt($export, ['sections', 'declarations', 'apiSurfaces']);
        $symbol = array_search('Example\\Service', array_column($symbols, 'name'), true);
        $surface = array_search('Example\\Service', array_column($surfaces, 'name'), true);
        $this->assertIsInt($symbol);
        $this->assertIsInt($surface);
        $declaration = ['sections', 'declarations', 'symbols', $symbol];
        $items = self::listAt($export, ['sections', 'declarations', 'apiSurfaces', $surface, 'items']);
        $instance = array_search('instance', array_column($items, 'name'), true);
        $this->assertIsInt($instance);
        $items = self::with($items, [$instance, 'line'], 99);
        $items = [
            $items[0],
            ['kind' => 'method', 'name' => 'run', 'line' => 20, 'status' => 'internal'],
            ...\array_slice($items, 1),
            ['kind' => 'property', 'name' => 'hidden', 'line' => 13, 'status' => 'candidate'],
            ['kind' => 'method', 'name' => 'guarded', 'line' => 28, 'status' => 'candidate'],
            ['kind' => 7, 'name' => 'NAME', 'line' => 8, 'status' => 'candidate'],
        ];
        $export = self::with($export, ['sections', 'declarations', 'apiSurfaces', $surface, 'items'], $items);
        $export = self::with($export, [...$declaration, 'methods', 0, 'signature'], 5);
        $export = self::with($export, [...$declaration, 'methods', 0, 'phpDoc'], ['not text']);
        $export = self::with($export, [...$declaration, 'methods', 4, 'visibility'], 'Public');
        $export = self::with($export, [...$declaration, 'members', 0, 'modifiers'], null);
        $export = self::with($export, [...$declaration, 'members', 2, 'internal'], null);
        $export = self::with($export, [...$declaration, 'members', 3, 'type'], null);
        $members = self::listAt($export, [...$declaration, 'members']);
        $export = self::with($export, [...$declaration, 'members'], [...$members, ['kind' => 7, 'name' => 'NAME', 'line' => 8, 'modifiers' => ['public'], 'internal' => false], 'not a member']);
        $content = PortalContentRecord::fields(new DocumentationPortalContent()->build($this->root, $this->encode($this->reseal($export)), false));

        $this->assertSame([], $content['issues']);
        $service = $this->pages($content)['Example\\Service'];
        $this->assertSame([['name' => 'run', 'kind' => 'method', 'line' => 20, 'status' => 'candidate', 'signature' => null, 'phpDoc' => null]], $service['methods']);
        $this->assertSame([['name' => 'count', 'kind' => 'property', 'line' => 12, 'status' => 'candidate', 'signature' => null, 'phpDoc' => null]], $service['members']);
    }

    #[Test]
    public function skipsTheMembersThatAnExportDoesNotDescribeAsMembers(): void
    {
        $export = $this->export();
        $symbols = self::listAt($export, ['sections', 'declarations', 'symbols']);
        $symbol = array_search('Example\\Service', array_column($symbols, 'name'), true);
        $this->assertIsInt($symbol);
        $declaration = ['sections', 'declarations', 'symbols', $symbol];
        $export = self::with($export, [...$declaration, 'methods'], 'run, create');
        $export = self::with($export, [...$declaration, 'members', 0, 'line'], '8');
        $export = self::with($export, [...$declaration, 'members', 2, 'name'], ['name']);
        $content = PortalContentRecord::fields(new DocumentationPortalContent()->build($this->root, $this->encode($this->reseal($export)), false));

        $this->assertSame([], $content['issues']);
        $service = $this->pages($content)['Example\\Service'];
        $this->assertSame([], $service['methods']);
        $this->assertSame(['count', 'instance'], array_column($service['members'], 'name'));
    }

    #[Test]
    public function reportsAnApiRouteWithoutItsDeclaration(): void
    {
        $export = $this->export();
        $surfaces = self::listAt($export, ['sections', 'declarations', 'apiSurfaces']);
        $surface = array_search('Example\\Mode', array_column($surfaces, 'name'), true);
        $this->assertIsInt($surface);
        $export = self::with($export, ['sections', 'declarations', 'apiSurfaces', $surface, 'name'], 'EXAMPLE\\MODE');
        $content = new DocumentationPortalContent()->build($this->root, $this->encode($this->reseal($export)), false);

        $this->assertTrue($content->catalog->passed);
        $this->assertContains('EXAMPLE\\MODE', array_column($content->catalog->routes, 'title'));
        $this->assertSame(['Cannot project API declaration: EXAMPLE\\MODE'], $content->issues);
        $this->assertSame([], $content->pages);
        $this->assertFalse($content->passed);
    }

    #[Test]
    public function refusesASourceTreeThatIsNotTheOneExported(): void
    {
        $bytes = $this->encode($this->export());
        $this->write('README.md', "# Changed\n");
        $content = new DocumentationPortalContent()->build($this->root, $bytes, false);

        $this->assertTrue($content->catalog->passed);
        $this->assertSame(['Local source inventory does not match the admitted artifact.'], $content->issues);
        $this->assertSame([], $content->pages);
        $this->assertSame([], $content->assets);
        $this->assertFalse($content->passed);

        $content = new DocumentationPortalContent()->build($this->root, $bytes);
        $this->assertSame(['Artifact 1: not admitted.'], $content->issues);
        $this->assertSame([], $content->pages);
        $this->assertFalse($content->passed);
    }

    /**
     * The content of each page by the title of its route.
     *
     * @param array<array-key, mixed> $content
     * @return array<string, array<array-key, mixed>>
     */
    private function pages(array $content): array
    {
        $pages = [];
        foreach (self::listAt($content, ['pages']) as $page) {
            $this->assertIsArray($page);
            $pages[$page['route']['title']] = $page['content'];
        }

        return $pages;
    }
}
