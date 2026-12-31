<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Core\DocumentationProvenance;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Documentation\GitEntry;
use KaririCode\Devkit\Documentation\GitHead;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\ObjectFormat;
use KaririCode\Devkit\Documentation\ObjectName;
use KaririCode\Devkit\Documentation\ProvenanceRecord;
use KaririCode\Devkit\Documentation\ProvenanceReport;
use KaririCode\Devkit\Exception\DocumentationProvenanceException;
use KaririCode\Devkit\Exception\InvalidDocumentationRepositoryException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

#[CoversClass(DocumentationProvenance::class)]
#[CoversClass(GitEntry::class)]
#[CoversClass(GitHead::class)]
#[CoversClass(ObjectFormat::class)]
#[CoversClass(ProvenanceRecord::class)]
#[CoversClass(ProvenanceReport::class)]
#[CoversClass(ObjectName::class)]
#[CoversClass(KnowledgeSection::class)]
#[CoversClass(DocumentationProvenanceException::class)]
#[CoversClass(InvalidDocumentationRepositoryException::class)]
final class DocumentationProvenanceTest extends DocumentationProjectTestCase
{
    #[Test]
    public function comparesTheInventoryToTheTreeOfHead(): void
    {
        $this->write('docs/guide.md', "# Guide\n");
        $this->write('docs/gone.md', "# Gone\n");
        $this->write('docs/run.sh', "#!/bin/sh\n");
        chmod($this->root . '/docs/run.sh', 0o755);
        $this->write('build.txt', 'not a documentation source');
        $this->write('src/Service.php', '<?php class Service {}');
        $this->commit('v1.0.0');
        $revision = trim(new ProcessExecutor($this->root)->execute('git', ['git', 'rev-parse', 'HEAD'], false)->stdout);
        $provenance = new DocumentationProvenance();

        $this->assertSame(['schemaVersion' => '1.0', 'revision' => $revision, 'objectFormat' => 'sha1', 'checked' => 7, 'issues' => []], ProvenanceRecord::fields($provenance->verify($this->root)));

        $this->write('README.md', "# Changed\n");
        $this->write('docs/untracked.md', "# Untracked\n");
        unlink($this->root . '/docs/gone.md');
        $this->assertSame([
            'schemaVersion' => '1.0',
            'revision' => $revision,
            'objectFormat' => 'sha1',
            'checked' => 7,
            'issues' => [
                'Source does not match revision: README.md',
                'Source does not match revision: docs/untracked.md',
                'Tracked source missing from inventory: docs/gone.md',
            ],
        ], ProvenanceRecord::fields($provenance->verify($this->root)));
    }

    #[Test]
    public function refusesAProjectBelowTheRepositoryRoot(): void
    {
        $this->commit('v1.0.0');
        mkdir($this->root . '/package');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Composer project must be the Git repository root.');
        new DocumentationProvenance()->verify($this->root . '/package');
    }

    #[Test]
    public function refusesARepositoryWithoutACommit(): void
    {
        $this->commit('v1.0.0');
        $executor = new ProcessExecutor($this->root);
        $this->assertTrue($executor->execute('git', ['git', 'update-ref', '-d', 'HEAD'], false)->success);

        try {
            new DocumentationProvenance()->verify($this->root);
            $this->fail('A repository without a commit was verified.');
        } catch (DocumentationProvenanceException $exception) {
            $this->assertInstanceOf(Runtime::class, $exception);
            $this->assertSame('Git provenance command failed.', $exception->getMessage());
            $this->assertSame('rev-parse', $exception->command);
        }
    }

    /** @return iterable<string, array{string, string, string, string}> The object format, revision and tree entry git answers with, and the refusal */
    public static function answersGitDoesNotGive(): iterable
    {
        $revision = str_repeat('a', 40);

        yield 'an object format of another kind' => ['md5', $revision, '', 'Unsupported Git object format.'];
        yield 'a revision that is no object name' => ['sha1', 'HEAD', '', 'Invalid Git revision.'];
        yield 'a tree entry of another form' => ['sha1', $revision, 'README.md', 'Malformed Git tree entry.'];
        yield 'a tree entry without a whole object name' => ['sha1', $revision, '100644 blob abc123\tREADME.md', 'Malformed Git tree entry.'];
    }

    #[Test]
    #[DataProvider('answersGitDoesNotGive')]
    public function refusesAnAnswerGitDoesNotGive(string $format, string $revision, string $entry, string $message): void
    {
        // A stand-in first on the PATH answers the questions the check asks git.
        $this->write('bin/git', <<<SH
            #!/bin/sh
            case "\$1 \$2" in
              'rev-parse --show-prefix') echo ;;
              'rev-parse --show-object-format') echo '{$format}' ;;
              'rev-parse --verify') echo '{$revision}' ;;
              'ls-tree -r') printf '%s\\0' '{$entry}' ;;
            esac

            SH);
        chmod($this->root . '/bin/git', 0o700);
        $path = (string) getenv('PATH');
        putenv('PATH=' . $this->root . '/bin:' . $path);

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage($message);
            new DocumentationProvenance()->verify($this->root);
        } finally {
            putenv('PATH=' . $path);
        }
    }

    #[Test]
    public function refusesASourceThatTheRevisionTracksAsASymbolicLink(): void
    {
        mkdir($this->root . '/docs');
        if (! @symlink('../README.md', $this->root . '/docs/guide.md')) {
            $this->markTestSkipped('Symbolic links are unavailable.');
        }
        $this->commit('v1.0.0');
        // The file holds the bytes of the link the revision tracks, so only its mode differs.
        unlink($this->root . '/docs/guide.md');
        $this->write('docs/guide.md', '../README.md');

        $this->assertSame(['Source does not match revision: docs/guide.md'], new DocumentationProvenance()->verify($this->root)->issues);
    }
}
