<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationCheckCommand;
use KaririCode\Devkit\Core\DocumentationInventory;
use KaririCode\Devkit\Core\DocumentationLint;
use KaririCode\Devkit\Core\DocumentationProvenance;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationCheckCommand::class)]
#[CoversClass(DocumentationInventory::class)]
#[CoversClass(DocumentationLint::class)]
#[CoversClass(DocumentationProvenance::class)]
final class DocumentationChecksTest extends KcodeTestCase
{
    #[Test]
    public function lintChecksSimpleRelativeLinksAndIgnoresFencedExamples(): void
    {
        mkdir($this->projectRoot . '/docs', 0o700);
        file_put_contents($this->projectRoot . '/docs/guide.md', "# Guide\n");
        $fence = str_repeat(\chr(96), 3);
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n[Guide](docs/guide.md)\n{$fence}md\n[Example](missing.md)\n{$fence}\n");
        $result = $this->kcode(['docs:lint']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

        file_put_contents($this->projectRoot . '/README.md', "# Demo\n# Extra\n[Broken](missing.md)\n{$fence}php\n");
        $result = $this->kcode(['docs:lint']);
        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('missing.md', $result['stdout']);
        $this->assertStringContainsString('unclosed fenced code block', $result['stdout']);
        $this->assertStringContainsString('exactly one ATX', $result['stdout']);
    }

    #[Test]
    public function provenanceRejectsChangedUntrackedAndDeletedSources(): void
    {
        $executor = new ProcessExecutor($this->projectRoot);
        if (! $executor->execute('git', ['git', '--version'], false)->success) {
            $this->markTestSkipped('Git is unavailable.');
        }

        file_put_contents($this->projectRoot . '/README.md', "# Demo\n");
        file_put_contents($this->projectRoot . '/LICENSE', 'MIT');
        mkdir($this->projectRoot . '/docs', 0o700);
        file_put_contents($this->projectRoot . '/docs/guide.md', "# Guide\n");

        foreach ([
            ['init'],
            ['add', 'composer.json', 'README.md', 'LICENSE', 'docs/guide.md'],
            ['-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgsign=false', 'commit', '-m', 'Fixture'],
        ] as $arguments) {
            $result = $executor->execute('git', ['git', ...$arguments], false);
            $this->assertTrue($result->success, $result->stderr);
        }

        $result = $this->kcode(['docs:provenance']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        file_put_contents($this->projectRoot . '/README.md', "# Changed\n");
        file_put_contents($this->projectRoot . '/docs/untracked.md', '# Untracked');
        unlink($this->projectRoot . '/docs/guide.md');

        $result = $this->kcode(['docs:provenance']);
        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('Source does not match revision: README.md', $result['stdout']);
        $this->assertStringContainsString('Source does not match revision: docs/untracked.md', $result['stdout']);
        $this->assertStringContainsString('Tracked source missing from inventory: docs/guide.md', $result['stdout']);
    }
}
