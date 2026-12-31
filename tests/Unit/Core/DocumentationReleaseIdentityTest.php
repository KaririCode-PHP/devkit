<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationReleaseIdentity;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\ReleaseRecord;
use KaririCode\Devkit\Documentation\ReleaseReport;
use KaririCode\Devkit\Documentation\ReleaseTag;
use KaririCode\Devkit\ValueObject\GitRevision;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationReleaseIdentity::class)]
#[CoversClass(ReleaseRecord::class)]
#[CoversClass(ReleaseReport::class)]
#[CoversClass(KnowledgeSection::class)]
final class DocumentationReleaseIdentityTest extends DocumentationProjectTestCase
{
    #[Test]
    public function bindsALocalTagToTheRevisionItNames(): void
    {
        $this->commit('v1.0.0');
        $head = trim(new ProcessExecutor($this->root)->execute('git', ['git', 'rev-parse', 'HEAD'], false)->stdout);
        $revision = GitRevision::from($head);
        $tag = ReleaseTag::tryFrom('v1.0.0');
        $other = ReleaseTag::tryFrom('v1.0.1');
        $this->assertInstanceOf(ReleaseTag::class, $tag);
        $this->assertInstanceOf(ReleaseTag::class, $other);
        $identity = new DocumentationReleaseIdentity();

        $this->assertSame(['schemaVersion' => '1.0', 'tag' => 'v1.0.0', 'revision' => $head, 'issues' => []], ReleaseRecord::fields($identity->verify($this->root, $tag, $revision)));
        $this->assertSame(
            ['Local release tag does not resolve to the inspected revision: v1.0.0'],
            $identity->verify($this->root, $tag, GitRevision::from(str_repeat('0', 40)))->issues,
        );
        $this->assertSame(
            ['Local release tag does not resolve to the inspected revision: v1.0.1'],
            $identity->verify($this->root, $other, $revision)->issues,
        );
    }
}
