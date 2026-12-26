<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;
use KaririCode\Devkit\Security\PortalScope;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PortalScope::class)]
final class PortalScopeTest extends TestCase
{
    private string $root = '';

    #[Override]
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/kcode-portal-scope-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0o700);
        file_put_contents($this->root . '/package.json', '{}');
        file_put_contents($this->root . '/package-lock.json', '{}');
    }

    #[Override]
    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    #[Test]
    public function resolvesTheExplicitScopeBeforeTheOutputExists(): void
    {
        $scope = $this->resolve();
        $this->assertSame(hash('sha256', PortalPolicyTest::document()), $scope->ownerDigest);
        $this->assertSame($this->root, $scope->root);
        $this->assertSame($this->root . '/package.json', $scope->manifest);
        $this->assertSame($this->root . '/package-lock.json', $scope->lock);
        $this->assertSame($this->root . '/dist', $scope->output);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAnotherRepository(): void
    {
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->resolve('other/repo');
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesMissingLock(): void
    {
        unlink($this->root . '/package-lock.json');
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->resolve();
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesLinkedLock(): void
    {
        unlink($this->root . '/package-lock.json');
        symlink($this->root . '/package.json', $this->root . '/package-lock.json');
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->resolve();
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesLinkedOutputParent(): void
    {
        symlink(sys_get_temp_dir(), $this->root . '/dist');
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->resolve(changes: ['output' => 'dist/nested']);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAFileAsOutput(): void
    {
        file_put_contents($this->root . '/dist', 'not a directory');
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->resolve();
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesLinkedProjectRoot(): void
    {
        mkdir($this->root . '/real');
        symlink($this->root . '/real', $this->root . '/linked');
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->resolve(changes: ['project_root' => 'linked']);
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesDanglingOutputLink(): void
    {
        symlink($this->root . '/absent', $this->root . '/dist');
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->resolve();
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAHardlinkedLock(): void
    {
        unlink($this->root . '/package-lock.json');
        link($this->root . '/package.json', $this->root . '/package-lock.json');
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->resolve();
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesAHardlinkedManifest(): void
    {
        link($this->root . '/package.json', $this->root . '/manifest-copy.json');
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->resolve();
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesUnpinnedPolicyAtScopeBoundary(): void
    {
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->expectExceptionMessage('Owner document integrity check failed.');
        PortalScope::resolve(PortalPolicyTest::document(), str_repeat('0', 64), $this->root, 'KaririCode-PHP/documentation');
    }

    /** @param array<string, mixed> $changes */
    private function resolve(string $repository = 'KaririCode-PHP/documentation', array $changes = []): PortalScope
    {
        $bytes = PortalPolicyTest::document($changes);

        return PortalScope::resolve($bytes, hash('sha256', $bytes), $this->root, $repository);
    }
}
