<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationPortalCommand;
use KaririCode\Devkit\Core\DocumentationPortalCatalog;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Documentation\Locale;
use KaririCode\Devkit\Exception\MissingDocumentationArtifactArgumentException;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationPortalCommand::class)]
#[CoversClass(DocumentationPortalCatalog::class)]
#[CoversClass(Locale::class)]
#[CoversClass(MissingDocumentationArtifactArgumentException::class)]
final class DocumentationPortalTest extends KcodeTestCase
{
    #[Test]
    public function buildsDeterministicRoutesAndSearchFromPreviewArtifacts(): void
    {
        $this->fixture();
        $result = $this->kcode(['docs:export']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        file_put_contents($this->projectRoot . '/knowledge.json', $result['stdout']);
        $this->assertSame(1, $this->kcode(['docs:portal', 'knowledge.json'])['exitCode']);
        $result = $this->kcode(['docs:portal', '--preview', 'knowledge.json']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($report['publicationRequired']);
        $this->assertTrue($report['passed']);
        $this->assertCount(1, $report['components']);
        $this->assertStringStartsWith('/components/example/library/snapshot-', $report['components'][0]['route']);
        $this->assertSame(array_column($report['routes'], 'path'), array_column($report['search'], 'path'));
        $kinds = array_column($report['routes'], 'kind');
        $this->assertContains('api-explicit-api', $kinds);
        $this->assertContains('api-candidate', $kinds);
        $this->assertContains('specification', $kinds);
        $this->assertContains('translation', $kinds);
        $this->assertNotContains('Demo\\Hidden', array_column($report['routes'], 'title'));
        $this->assertNotContains('docs/quality/report.json', array_column($report['routes'], 'source'));
        $rows = array_column($report['routes'], null, 'title');
        $this->assertSame('pt-BR', $rows['README.pt-br.md']['locale']);
        $this->assertSame(hash_file('sha256', $this->projectRoot . '/src/Service.php'), $rows['Demo\\Service']['sha256']);
        $this->assertSame($result['stdout'], $this->kcode(['docs:portal', '--preview', 'knowledge.json'])['stdout']);
        $this->assertSame(1, $this->kcode(['docs:portal', '--preview', 'knowledge.json', 'knowledge.json'])['exitCode']);
    }

    #[Test]
    public function defaultsToReleaseAdmission(): void
    {
        $executor = new ProcessExecutor($this->projectRoot);
        if (! $executor->execute('git', ['git', '--version'], false)->success) {
            $this->markTestSkipped('Git unavailable.');
        }
        $this->fixture();
        foreach ([
            ['init'],
            ['add', 'composer.json', 'README.md', 'README.pt-br.md', 'LICENSE', 'docs', 'src'],
            ['-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgsign=false', 'commit', '-m', 'Fixture'],
            ['tag', 'v1.2.3'],
        ] as $arguments) {
            $result = $executor->execute('git', ['git', ...$arguments], false);
            $this->assertTrue($result->success, $result->stderr);
        }
        $result = $this->kcode(['docs:export', '--release=v1.2.3']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        file_put_contents($this->projectRoot . '/knowledge.json', $result['stdout']);
        $result = $this->kcode(['docs:portal', 'knowledge.json']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($report['publicationRequired']);
        $this->assertSame('/components/example/library/v1.2.3/', $report['components'][0]['route']);
    }

    #[Test]
    public function printsItsUsageAndPurpose(): void
    {
        $result = $this->kcode(['docs:portal', '--help']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame("Usage: kcode docs:portal [--preview] FILE [FILE...]\n\nProject admitted exports into a versioned portal catalog (host, JSON)\n", $result['stdout']);
    }

    #[Test]
    public function refusesToBuildACatalogWithoutEveryArtifactItNames(): void
    {
        file_put_contents($this->projectRoot . '/knowledge.json', '{}');
        $refusals = [
            'Expected knowledge artifact file paths.' => [[], ['--preview']],
            'Cannot read knowledge artifact: missing.json' => [['missing.json'], ['--preview', 'knowledge.json', 'missing.json']],
            'Cannot read knowledge artifact: src' => [['src']],
        ];

        foreach ($refusals as $message => $invocations) {
            foreach ($invocations as $arguments) {
                $result = $this->kcode(['docs:portal', ...$arguments]);

                $this->assertSame(1, $result['exitCode'], implode(' ', $arguments));
                $this->assertSame('', $result['stdout']);
                $this->assertStringContainsString($message, $result['stderr']);
            }
        }
    }

    #[Test]
    public function doesNotEchoAnArtifactArgumentThatSpansMultipleLines(): void
    {
        $result = $this->kcode(['docs:portal', "missing\nsecond-line.json"]);

        $this->assertSame(1, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('Cannot read knowledge artifact.', $result['stderr']);
        $this->assertStringNotContainsString('second-line.json', $result['stderr']);
    }

    private function fixture(): void
    {
        $this->writeComposerJson(['name' => 'example/library', 'require' => ['php' => '^8.4']]);
        mkdir($this->projectRoot . '/docs/spec', 0o700, true);
        mkdir($this->projectRoot . '/docs/quality', 0o700);
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n");
        file_put_contents($this->projectRoot . '/README.pt-br.md', "# Demo\n");
        file_put_contents($this->projectRoot . '/LICENSE', 'MIT');
        file_put_contents($this->projectRoot . '/docs/spec/SPEC.md', '# Specification');
        file_put_contents($this->projectRoot . '/docs/quality/report.json', '{}');
        file_put_contents($this->projectRoot . '/src/Service.php', '<?php namespace Demo; /** @api */ class Service {} class Candidate {} /** @internal */ class Hidden {}');
    }
}
