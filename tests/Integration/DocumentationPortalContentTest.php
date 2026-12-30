<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationPortalContentCommand;
use KaririCode\Devkit\Core\DocumentationPortalContent;
use KaririCode\Devkit\Exception\MissingDocumentationArtifactArgumentException;
use KaririCode\Devkit\Exception\UnreadableKnowledgeArtifactException;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationPortalContentCommand::class)]
#[CoversClass(DocumentationPortalContent::class)]
#[CoversClass(MissingDocumentationArtifactArgumentException::class)]
#[CoversClass(UnreadableKnowledgeArtifactException::class)]
final class DocumentationPortalContentTest extends KcodeTestCase
{
    #[Test]
    public function hydratesVerifiedMarkdownAndPublicApiWithoutEvidencePayloads(): void
    {
        mkdir($this->projectRoot . '/docs/quality', 0o700, true);
        file_put_contents($this->projectRoot . '/README.md', "# Demo\nVerified source.\n");
        file_put_contents($this->projectRoot . '/LICENSE', 'MIT');
        file_put_contents($this->projectRoot . '/docs/quality/report.json', '{"private":"payload"}');
        file_put_contents($this->projectRoot . '/src/Service.php', <<<'PHP'
            <?php
            namespace Demo;
            /** @api */
            class Service
            {
                public string $name;
                public function run(int $value): string {}
                /** @internal */
                public function hidden(): void {}
                private function secret(): void {}
            }
            PHP);
        $export = $this->kcode(['docs:export']);
        $this->assertSame(0, $export['exitCode'], $export['stdout'] . $export['stderr']);
        file_put_contents($this->projectRoot . '/knowledge.json', $export['stdout']);
        $this->assertSame(1, $this->kcode(['docs:portal:content', 'knowledge.json'])['exitCode']);
        $result = $this->kcode(['docs:portal:content', '--preview', 'knowledge.json']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($report['passed']);
        $pages = [];
        foreach ($report['pages'] as $page) {
            $pages[$page['route']['title']] = $page['content'];
        }
        $this->assertSame("# Demo\nVerified source.\n", $pages['README.md']['text']);
        $this->assertSame(['run'], array_column($pages['Demo\\Service']['methods'], 'name'));
        $this->assertSame(['name'], array_column($pages['Demo\\Service']['members'], 'name'));
        $this->assertStringContainsString('int $value', $pages['Demo\\Service']['methods'][0]['signature']);
        $this->assertSame('architecture', $pages['Architecture']['format']);
        $this->assertSame('evidence-index', $pages['Evidence']['format']);
        $this->assertSame('docs/quality/report.json', $pages['Evidence']['sources'][0]['path']);
        $this->assertStringNotContainsString('payload', $result['stdout']);
        $this->assertSame($result['stdout'], $this->kcode(['docs:portal:content', '--preview', 'knowledge.json'])['stdout']);

        file_put_contents($this->projectRoot . '/README.md', "# Changed\n");
        $result = $this->kcode(['docs:portal:content', '--preview', 'knowledge.json']);
        $this->assertSame(1, $result['exitCode']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([], $report['pages']);
        $this->assertStringContainsString('inventory does not match', $report['issues'][0]);
    }

    #[Test]
    public function printsItsUsageAndPurpose(): void
    {
        $result = $this->kcode(['docs:portal:content', '--help']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame("Usage: kcode docs:portal:content [--preview] FILE\n\nHydrate portal pages from an admitted artifact and local source hashes (host, JSON)\n", $result['stdout']);
    }

    #[Test]
    public function refusesAnythingButOneReadableArtifact(): void
    {
        file_put_contents($this->projectRoot . '/knowledge.json', '{}');
        $refusals = [
            'Expected one knowledge artifact file.' => [[], ['--preview'], ['knowledge.json', 'knowledge.json']],
            'Cannot read knowledge artifact: missing.json' => [['missing.json'], ['--preview', 'missing.json']],
            'Cannot read knowledge artifact: src' => [['src']],
        ];

        foreach ($refusals as $message => $invocations) {
            foreach ($invocations as $arguments) {
                $result = $this->kcode(['docs:portal:content', ...$arguments]);

                $this->assertSame(1, $result['exitCode'], implode(' ', $arguments));
                $this->assertSame('', $result['stdout']);
                $this->assertStringContainsString($message, $result['stderr']);
            }
        }
    }
}
