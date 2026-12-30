<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use InvalidArgumentException;
use KaririCode\Devkit\Core\DocumentationReleaseIdentity;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Documentation\ReleaseRecord;
use KaririCode\Devkit\Documentation\ReleaseReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationReleaseIdentity::class)]
#[CoversClass(ReleaseRecord::class)]
#[CoversClass(ReleaseReport::class)]
final class DocumentationReleaseIdentityTest extends DocumentationProjectTestCase
{
    #[Test]
    #[DataProvider('tags')]
    public function acceptsOnlyAVersionTagWithoutBuildMetadata(string $tag, bool $valid): void
    {
        $this->assertSame($valid, DocumentationReleaseIdentity::validTag($tag));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function tags(): iterable
    {
        yield 'with a v' => ['v1.2.3', true];
        yield 'with an upper-case V' => ['V1.2.3', true];
        yield 'without a prefix' => ['1.2.3', true];
        yield 'pre-release' => ['v1.2.3-rc.1', true];
        yield 'pre-release of two words' => ['v0.10.0-beta-2', true];
        yield 'two numbers' => ['v1.2', false];
        yield 'leading zero' => ['v01.2.3', false];
        yield 'build metadata' => ['v1.2.3+build', false];
        yield 'empty pre-release' => ['v1.2.3-', false];
        yield 'a name' => ['latest', false];
        yield 'final line break' => ["v1.2.3\n", false];
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAnythingButAVersionTagBeforeItAsksGit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected a version tag such as v1.2.3.');
        new DocumentationReleaseIdentity()->verify($this->root, 'latest', str_repeat('0', 40));
    }

    #[Test]
    public function bindsALocalTagToTheRevisionItNames(): void
    {
        $this->commit('v1.0.0');
        $revision = trim(new ProcessExecutor($this->root)->execute('git', ['git', 'rev-parse', 'HEAD'], false)->stdout);
        $identity = new DocumentationReleaseIdentity();

        $this->assertSame(['schemaVersion' => '1.0', 'tag' => 'v1.0.0', 'revision' => $revision, 'issues' => []], ReleaseRecord::fields($identity->verify($this->root, 'v1.0.0', $revision)));
        $this->assertSame(
            ['Local release tag does not resolve to the inspected revision: v1.0.0'],
            $identity->verify($this->root, 'v1.0.0', str_repeat('0', 40))->issues,
        );
        $this->assertSame(
            ['Local release tag does not resolve to the inspected revision: v1.0.1'],
            $identity->verify($this->root, 'v1.0.1', $revision)->issues,
        );
    }
}
