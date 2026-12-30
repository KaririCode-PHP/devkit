<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\RasterFormat;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceFolder;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SourceFolder::class)]
#[CoversClass(RasterFormat::class)]
#[CoversClass(Source::class)]
final class SourceFolderTest extends TestCase
{
    #[Test]
    public function isTheFirstSegmentOfAPathThatGoesOn(): void
    {
        foreach (['docs/guide.md' => SourceFolder::Documents, 'src/A/B.php' => SourceFolder::Implementation, 'tests/ATest.php' => SourceFolder::Tests, 'examples/a.php' => SourceFolder::Examples] as $path => $folder) {
            $this->assertSame($folder, SourceFolder::ofPath($path), $path);
            $this->assertSame($folder, new Source($path, SourceRole::Document, Sha256::of(''))->folder(), $path);
        }
        foreach (['', 'docs', 'README.md', 'Docs/guide.md', '/docs/guide.md', 'vendor/docs/guide.md'] as $path) {
            $this->assertNull(SourceFolder::ofPath($path), $path);
        }
    }

    #[Test]
    public function givesTheRoleOfItsFiles(): void
    {
        $roles = [
            'docs/guide.md' => SourceRole::Document,
            'docs/adr.md' => SourceRole::Document,
            'docs/adr/ADR-001.md' => SourceRole::Decision,
            'docs/ADR/nested/ADR-002.md' => SourceRole::Decision,
            'docs/spec/api.md' => SourceRole::Specification,
            'docs/quality/report.json' => SourceRole::Evidence,
            'docs/guides/adr/note.md' => SourceRole::Document,
            'docs/assets/notes.md' => SourceRole::Document,
            'docs/assets/logo.PNG' => SourceRole::Asset,
            'docs/assets/photo.jpeg' => SourceRole::Asset,
            'src/adr/A.php' => SourceRole::Implementation,
            'tests/spec/ATest.php' => SourceRole::Test,
            'examples/quality/a.php' => SourceRole::Example,
        ];
        foreach ($roles as $path => $role) {
            $this->assertTrue(SourceFolder::ofPath($path)?->accepts($path), $path);
            $this->assertSame($role, SourceFolder::ofPath($path)->role($path), $path);
        }
    }

    #[Test]
    public function acceptsItsOwnExtensionsAndImagesOnlyAmongTheAssets(): void
    {
        $extensions = [
            'docs/x' => ['md', 'adoc', 'rst', 'json', 'yaml', 'yml', 'php', 'csv', 'tsv', 'sh', 'MD'],
            'docs/assets/x' => ['md', 'png', 'jpg', 'jpeg', 'webp', 'WebP'],
            'src/x' => ['php', 'PHP'],
            'tests/x' => ['php'],
            'examples/x' => ['php', 'md', 'json', 'yaml', 'yml'],
        ];
        $others = [
            'docs/x' => ['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg', 'html', ''],
            'docs/assets/x' => ['gif', 'svg'],
            'src/x' => ['md', 'json', 'png'],
            'tests/x' => ['json', 'phpt'],
            'examples/x' => ['sh', 'png', 'csv'],
        ];
        foreach ($extensions as $path => $accepted) {
            foreach ($accepted as $extension) {
                $this->assertTrue(SourceFolder::ofPath($path)?->accepts($path . '.' . $extension), $path . '.' . $extension);
            }
            foreach ($others[$path] as $extension) {
                $this->assertFalse(SourceFolder::ofPath($path)?->accepts($path . '.' . $extension), $path . '.' . $extension);
            }
        }
    }
}
