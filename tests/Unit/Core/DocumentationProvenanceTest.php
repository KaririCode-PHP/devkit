<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationProvenance;
use KaririCode\Devkit\Core\ProcessExecutor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

#[CoversClass(DocumentationProvenance::class)]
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

        $this->assertSame(['schemaVersion' => '1.0', 'revision' => $revision, 'objectFormat' => 'sha1', 'checked' => 7, 'issues' => []], $provenance->verify($this->root));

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
        ], $provenance->verify($this->root));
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

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Git provenance command failed: rev-parse');
        new DocumentationProvenance()->verify($this->root);
    }
}
