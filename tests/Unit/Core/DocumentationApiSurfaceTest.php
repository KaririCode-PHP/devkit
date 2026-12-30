<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationApiDeclaration;
use KaririCode\Devkit\Core\DocumentationApiSurface;
use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Documentation\ApiItem;
use KaririCode\Devkit\Documentation\ApiStatus;
use KaririCode\Devkit\Documentation\ApiSurface;
use KaririCode\Devkit\Documentation\ApiSurfaceRecord;
use KaririCode\Devkit\Documentation\PhpDoc;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationApiSurface::class)]
#[CoversClass(DocumentationApiDeclaration::class)]
#[CoversClass(ApiItem::class)]
#[CoversClass(ApiStatus::class)]
#[CoversClass(ApiSurface::class)]
#[CoversClass(ApiSurfaceRecord::class)]
#[CoversClass(PhpDoc::class)]
final class DocumentationApiSurfaceTest extends DocumentationProjectTestCase
{
    #[Test]
    public function classifiesEachDeclarationAndCountsTheDocumentedCandidates(): void
    {
        $this->write('src/Surface.php', <<<'PHP'
            <?php
            namespace Demo;

            /** @api */
            class Surface
            {
                /** Count. */
                public int $count = 1;
                private int $secret = 0;
                protected const LIMIT = 3;
                public const NAME = 'surface';
                /** @internal */
                public string $hidden = '';
                /** @internal */
                public function close(): void {}
                /** Run it. @API */
                public function run(): void {}
                public function missing(): void {}
                /** Help. */
                protected function helper(): void {}
            }
            /** @internal */
            interface Hidden { /** @api */ public function run(): void; }
            enum Mode { case On; }

            PHP);
        $item = static fn(string $kind, string $name, int $line, string $status, bool $documented): array => [
            'kind' => $kind, 'name' => $name, 'line' => $line, 'status' => $status, 'documented' => $documented,
        ];

        $this->assertSame([
            [
                'name' => 'Demo\\Surface',
                'items' => [
                    $item('class', 'Demo\\Surface', 5, 'explicit-api', true),
                    $item('method', 'close', 15, 'internal', true),
                    $item('method', 'run', 17, 'explicit-api', true),
                    $item('method', 'missing', 18, 'candidate', false),
                    $item('method', 'helper', 20, 'non-public', true),
                    $item('property', 'count', 8, 'candidate', true),
                    $item('property', 'secret', 9, 'non-public', false),
                    $item('constant', 'LIMIT', 10, 'non-public', false),
                    $item('constant', 'NAME', 11, 'candidate', false),
                    $item('property', 'hidden', 13, 'internal', true),
                ],
                'candidates' => 5,
                'documented' => 3,
                'undocumented' => 2,
            ],
            [
                'name' => 'Demo\\Hidden',
                'items' => [$item('interface', 'Demo\\Hidden', 23, 'internal', true), $item('method', 'run', 23, 'internal', true)],
                'candidates' => 0,
                'documented' => 0,
                'undocumented' => 0,
            ],
            [
                'name' => 'Demo\\Mode',
                'items' => [$item('enum', 'Demo\\Mode', 24, 'candidate', false), $item('enum-case', 'On', 24, 'candidate', false)],
                'candidates' => 2,
                'documented' => 0,
                'undocumented' => 2,
            ],
        ], array_map(ApiSurfaceRecord::fields(...), new DocumentationApiSurface()->build(new DocumentationSymbols()->extract($this->root)->symbols)));
    }
}
