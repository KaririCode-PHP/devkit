<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use JsonException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Core\DocumentationInventory;
use KaririCode\Devkit\Documentation\Inventory;
use KaririCode\Devkit\Documentation\InventoryRecord;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\Package;
use KaririCode\Devkit\Documentation\RasterFormat;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceFolder;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Exception\InvalidDocumentationSourceException;
use KaririCode\Devkit\Exception\UnusableDocumentationSourceException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

#[CoversClass(DocumentationInventory::class)]
#[CoversClass(Inventory::class)]
#[CoversClass(InventoryRecord::class)]
#[CoversClass(Package::class)]
#[CoversClass(RasterFormat::class)]
#[CoversClass(Source::class)]
#[CoversClass(SourceRole::class)]
#[CoversClass(SourceFolder::class)]
#[CoversClass(KnowledgeSection::class)]
final class DocumentationInventoryTest extends DocumentationProjectTestCase
{
    #[Test]
    public function inventoriesEachSourceWithItsRoleAndDigestInPathOrder(): void
    {
        $files = [
            'CHANGELOG.md' => "# Changelog\n",
            'CONTRIBUTING.md' => "# Contributing\n",
            'README.pt-br.md' => "# Exemplo\n",
            'SECURITY.md' => "# Security\n",
            'docs/adr/ADR-001-choice.md' => "# ADR-001\n",
            'docs/assets/logo.PNG' => "\x89PNG\r\n\x1a\n",
            'docs/assets/notes.md' => "# Notes\n",
            'docs/guide.md' => "# Guide\n",
            'docs/quality/report.json' => '{}',
            'docs/spec/api.md' => "# API\n",
            'examples/basic.php' => "<?php\n",
            'examples/readme.yaml' => "a: 1\n",
            'src/Example.php' => "<?php\n",
            'tests/ExampleTest.php' => "<?php\n",
        ];
        foreach ($files as $path => $bytes) {
            $this->write($path, $bytes);
        }
        // Not inventoried: a file outside the extensions of its directory, an image outside docs/assets/, a file in
        // a directory that is not scanned, and a root file that is not one of the listed ones.
        $this->write('docs/diagram.png', "\x89PNG\r\n\x1a\n");
        $this->write('docs/assets/logo.svg', '<svg/>');
        $this->write('src/notes.txt', 'notes');
        $this->write('tests/fixture.json', '{}');
        $this->write('build/report.md', '# Ignored');
        $this->write('NOTICE.md', '# Ignored');

        $roles = [
            'CHANGELOG.md' => 'changelog',
            'CONTRIBUTING.md' => 'contribution',
            'LICENSE' => 'license',
            'README.md' => 'overview',
            'README.pt-br.md' => 'translation',
            'SECURITY.md' => 'security',
            'composer.json' => 'package',
            'docs/adr/ADR-001-choice.md' => 'decision',
            'docs/assets/logo.PNG' => 'asset',
            'docs/assets/notes.md' => 'document',
            'docs/guide.md' => 'document',
            'docs/quality/report.json' => 'evidence',
            'docs/spec/api.md' => 'specification',
            'examples/basic.php' => 'example',
            'examples/readme.yaml' => 'example',
            'src/Example.php' => 'implementation',
            'tests/ExampleTest.php' => 'test',
        ];
        $expected = [];
        foreach ($roles as $path => $role) {
            $expected[] = ['path' => $path, 'role' => $role, 'sha256' => hash('sha256', (string) file_get_contents($this->root . '/' . $path))];
        }

        $this->assertSame([
            'schemaVersion' => '1.0',
            'package' => ['name' => 'example/library', 'php' => '^8.4'],
            'sources' => $expected,
            'issues' => [],
        ], InventoryRecord::fields(new DocumentationInventory()->discover($this->root)));
    }

    #[Test]
    #[DataProvider('paths')]
    public function acceptsTheRootFilesAndTheFilesOfTheSourceDirectoriesItReads(string $path, bool $accepted): void
    {
        $this->assertSame($accepted, new DocumentationInventory()->acceptsPath($path));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function paths(): iterable
    {
        yield 'package manifest' => ['composer.json', true];
        yield 'license' => ['LICENSE', true];
        yield 'another root file' => ['NOTICE.md', false];
        yield 'a source directory itself' => ['docs', false];
        yield 'another directory' => ['vendor/autoload.php', false];
        yield 'document' => ['docs/guide.md', true];
        yield 'shell script in docs' => ['docs/tools/run.sh', true];
        yield 'image among the assets' => ['docs/assets/logo.webp', true];
        yield 'image with an upper-case extension' => ['docs/assets/photo.JPEG', true];
        yield 'image outside the assets' => ['docs/logo.png', false];
        yield 'image in the source' => ['src/logo.png', false];
        yield 'PHP source' => ['src/Example.php', true];
        yield 'Markdown in the source' => ['src/README.md', false];
        yield 'Markdown example' => ['examples/README.md', true];
        yield 'PHP test' => ['tests/ExampleTest.php', true];
    }

    #[Test]
    public function reportsTheRequiredSourcesAndPackageMetadataThatAreMissing(): void
    {
        unlink($this->root . '/README.md');
        unlink($this->root . '/LICENSE');
        $this->write('composer.json', '{"name": "Example/Library", "require": {"ext-json": "*"}}');

        $inventory = new DocumentationInventory()->discover($this->root);

        $this->assertSame('Example/Library', $inventory->package->name);
        $this->assertSame('', $inventory->package->php);
        $this->assertSame([
            'Missing required source: README.md',
            'Missing required source: LICENSE',
            'Missing or invalid Composer package name.',
            'Missing Composer PHP constraint.',
        ], $inventory->issues);
    }

    #[Test]
    public function takesABlankPhpConstraintForAMissingOne(): void
    {
        $this->write('composer.json', '{"name": "example/library", "require": {"php": " "}}');

        $this->assertSame(['Missing Composer PHP constraint.'], new DocumentationInventory()->discover($this->root)->issues);
    }

    #[Test]
    public function readsPackageMetadataOfAnotherTypeAsMissing(): void
    {
        $this->write('composer.json', '{"name": 5, "require": "php"}');

        $inventory = new DocumentationInventory()->discover($this->root);

        $this->assertSame('', $inventory->package->name);
        $this->assertSame('', $inventory->package->php);
        $this->assertSame(['Missing or invalid Composer package name.', 'Missing Composer PHP constraint.'], $inventory->issues);
    }

    #[Test]
    public function refusesAManifestThatHoldsNoPackageMetadata(): void
    {
        $this->write('composer.json', '"example/library"');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('composer.json must contain package metadata.');
        new DocumentationInventory()->discover($this->root);
    }

    #[Test]
    public function refusesAManifestThatIsNotJson(): void
    {
        $this->write('composer.json', '{"name": ');

        $this->expectException(JsonException::class);
        new DocumentationInventory()->discover($this->root);
    }

    #[Test]
    public function refusesAProjectWithoutAManifest(): void
    {
        unlink($this->root . '/composer.json');

        $warnings = $this->warningsOf(function (): void {
            try {
                new DocumentationInventory()->discover($this->root);
                $this->fail('A project without composer.json was inventoried.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Cannot read composer.json.', $exception->getMessage());
            }
        });

        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('Failed to open stream: No such file or directory', $warnings[0]);
    }

    #[Test]
    public function refusesASourceItCannotRead(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        $this->write('docs/private.md', '# Private');
        chmod($this->root . '/docs/private.md', 0o000);

        $warnings = $this->warningsOf(function (): void {
            try {
                new DocumentationInventory()->discover($this->root);
                $this->fail('An unreadable source was inventoried.');
            } catch (UnusableDocumentationSourceException $exception) {
                $this->assertInstanceOf(Runtime::class, $exception);
                $this->assertSame('Cannot hash documentation source.', $exception->getMessage());
                $this->assertSame('docs/private.md', $exception->path);
            }
        });

        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('Failed to open stream: Permission denied', $warnings[0]);
    }

    #[Test]
    public function refusesASymbolicLinkAmongTheSources(): void
    {
        mkdir($this->root . '/docs');
        if (! @symlink($this->root . '/README.md', $this->root . '/docs/guide.md')) {
            $this->markTestSkipped('Symbolic links are unavailable.');
        }

        try {
            new DocumentationInventory()->discover($this->root);
            $this->fail('A symbolic link was inventoried.');
        } catch (InvalidDocumentationSourceException $exception) {
            $this->assertInstanceOf(Configuration::class, $exception);
            $this->assertSame('Documentation source cannot be a symbolic link.', $exception->getMessage());
            $this->assertSame($this->root . '/docs/guide.md', $exception->path);
        }
    }

    /**
     * The PHP warnings a call raises, which it then handles itself.
     *
     * @return list<string>
     */
    private function warningsOf(callable $call): array
    {
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });

        try {
            $call();
        } finally {
            restore_error_handler();
        }

        return $warnings;
    }
}
