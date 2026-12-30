<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationExportCommand;
use KaririCode\Devkit\Core\DocumentationKnowledgeExport;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationExportCommand::class)]
#[CoversClass(DocumentationKnowledgeExport::class)]
final class DocumentationExportTest extends KcodeTestCase
{
    #[Test]
    public function exportsDeterministicVersionedSectionsAndContentDigests(): void
    {
        $this->fixture();
        $result = $this->kcode(['docs:export']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('1.0', $report['schemaVersion']);
        $this->assertSame('kariricode/demo', $report['package']['name']);
        $this->assertTrue($report['passed']);
        $this->assertNull($report['revision']);
        $this->assertFalse($report['provenanceRequested']);
        $this->assertSame(['inventory', 'declarations', 'architecture', 'traceability', 'examples', 'lint', 'references'], array_keys($report['sections']));
        $this->assertSame(\count($report['sections']['inventory']['sources']), $report['sourceCount']);
        foreach ($report['manifest'] as $entry) {
            $section = $report['sections'][$entry['name']];
            $this->assertSame($section['schemaVersion'], $entry['schemaVersion']);
            $this->assertSame(hash('sha256', json_encode($section, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)), $entry['sha256']);
        }
        $this->assertSame($report['manifest'][0]['sha256'], $report['inventorySha256']);
        $this->assertSame(hash('sha256', json_encode($report['sections'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)), $report['sectionsSha256']);
        $this->assertSame($result['stdout'], $this->kcode(['docs:export'])['stdout']);

        file_put_contents($this->projectRoot . '/README.md', "# Demo\n[Broken](missing.md)\n");
        $result = $this->kcode(['docs:export']);
        $this->assertSame(1, $result['exitCode']);
        $changed = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($changed['passed']);
        $this->assertNotSame($report['inventorySha256'], $changed['inventorySha256']);
        $this->assertNotSame($report['sectionsSha256'], $changed['sectionsSha256']);
        $this->assertStringContainsString('lint:', $changed['issues'][0]);
    }

    #[Test]
    public function optionallyBindsExportToInventoriedGitRevision(): void
    {
        $executor = new ProcessExecutor($this->projectRoot);
        if (! $executor->execute('git', ['git', '--version'], false)->success) {
            $this->markTestSkipped('Git is unavailable.');
        }
        $this->fixture();
        foreach ([
            ['init'],
            ['add', 'composer.json', 'README.md', 'LICENSE', 'src/Service.php'],
            ['-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgsign=false', 'commit', '-m', 'Fixture'],
        ] as $arguments) {
            $result = $executor->execute('git', ['git', ...$arguments], false);
            $this->assertTrue($result->success, $result->stderr);
        }
        $result = $this->kcode(['docs:export', '--provenance']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($report['provenanceRequested']);
        $this->assertSame($report['sections']['provenance']['revision'], $report['revision']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}([0-9a-f]{24})?$/D', $report['revision']);
        file_put_contents($this->projectRoot . '/src/Service.php', '<?php class Changed {}');
        $result = $this->kcode(['docs:export', '--provenance']);
        $this->assertSame(1, $result['exitCode']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($report['passed']);
        $this->assertContains('provenance: Source does not match revision: src/Service.php', $report['issues']);
    }

    #[Test]
    public function printsItsUsageAndPurpose(): void
    {
        $result = $this->kcode(['docs:export', '--help']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame("Usage: kcode docs:export [--provenance | --release=TAG]\n\nExport versioned documentation knowledge and section hashes (host, JSON)\n", $result['stdout']);
    }

    #[Test]
    public function refusesArgumentsOtherThanOneOfItsOptions(): void
    {
        foreach ([['--unknown'], ['--provenance', '--provenance'], ['--provenance', '--release=v1.2.3'], ['--release']] as $arguments) {
            $result = $this->kcode(['docs:export', ...$arguments]);

            $this->assertSame(1, $result['exitCode'], implode(' ', $arguments));
            $this->assertSame('', $result['stdout']);
            $this->assertStringContainsString('Expected --provenance, --release=TAG or no arguments.', $result['stderr']);
        }
    }

    #[Test]
    public function bindsAReleaseExportToTheRevisionOfItsLocalTag(): void
    {
        $executor = new ProcessExecutor($this->projectRoot);
        if (! $executor->execute('git', ['git', '--version'], false)->success) {
            $this->markTestSkipped('Git is unavailable.');
        }
        $this->fixture();
        foreach ([
            ['init'],
            ['add', 'composer.json', 'README.md', 'LICENSE', 'src/Service.php'],
            ['-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgsign=false', 'commit', '-m', 'Fixture'],
            ['-c', 'tag.gpgsign=false', 'tag', 'v1.2.3'],
        ] as $arguments) {
            $result = $executor->execute('git', ['git', ...$arguments], false);
            $this->assertTrue($result->success, $result->stderr);
        }
        $revision = trim($executor->execute('git', ['git', 'rev-parse', 'HEAD'], false)->stdout);

        $result = $this->kcode(['docs:export', '--release=v1.2.3']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($report['passed']);
        $this->assertTrue($report['provenanceRequested']);
        $this->assertSame($revision, $report['revision']);

        $result = $this->kcode(['docs:export', '--release=v9.9.9']);
        $this->assertSame(1, $result['exitCode']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($report['passed']);
        $this->assertContains('release: Local release tag does not resolve to the inspected revision: v9.9.9', $report['issues']);

        foreach (['', 'v1.2', 'latest', 'v1.2.3+build'] as $tag) {
            $result = $this->kcode(['docs:export', '--release=' . $tag]);
            $this->assertSame([1, '', "✗ Expected a version tag such as v1.2.3.\n"], [$result['exitCode'], $result['stdout'], $result['stderr']], $tag);
        }
    }

    private function fixture(): void
    {
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n");
        file_put_contents($this->projectRoot . '/LICENSE', 'MIT');
        file_put_contents($this->projectRoot . '/src/Service.php', '<?php /** Service. */ class Service {}');
    }
}
