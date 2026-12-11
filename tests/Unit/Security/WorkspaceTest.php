<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\Workspace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Workspace::class)]
final class WorkspaceTest extends TestCase
{
    /** @var list<string> */
    private array $created = [];

    protected function tearDown(): void
    {
        foreach ($this->created as $directory) {
            Workspace::remove($directory);
        }
    }

    #[Test]
    public function createsADirectoryOnlyItsOwnerCanEnterWithItsSubdirectories(): void
    {
        $directory = $this->create(['home', 'bin']);

        $this->assertMatchesRegularExpression('~/kcode-workspace-test-[0-9a-f]{16}\z~', $directory);
        $this->assertSame(realpath($directory), $directory);
        foreach (['', '/home', '/bin'] as $entry) {
            $this->assertSame(0o700, fileperms($directory . $entry) & 0o777);
        }
        $this->assertNotSame($directory, $this->create());
    }

    #[Test]
    public function createsTheDirectoryInTheParentItIsGiven(): void
    {
        $parent = $this->create();
        $directory = Workspace::create('kcode-workspace-test-', [], $parent);

        $this->assertIsString($directory);
        $this->assertSame($parent, \dirname($directory));
        $this->assertSame(0o700, fileperms($directory) & 0o777);
        $this->assertNull(Workspace::create('kcode-workspace-test-', [], $parent . '/missing'));
    }

    #[Test]
    public function createsNothingWhenASubdirectoryCannotBeCreated(): void
    {
        $before = glob(sys_get_temp_dir() . '/kcode-workspace-test-*');

        $this->assertNull(Workspace::create('kcode-workspace-test-', ['home', 'missing/parent']));
        $this->assertSame($before, glob(sys_get_temp_dir() . '/kcode-workspace-test-*'));
    }

    #[Test]
    public function createsNothingUnderADirectoryThatDoesNotExist(): void
    {
        $this->assertNull(Workspace::create('kcode-workspace-test-missing/'));
        $this->assertSame([], glob(sys_get_temp_dir() . '/kcode-workspace-test-missing*'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function removesWhatTheDirectoryHoldsWithoutFollowingLinks(): void
    {
        $outside = $this->create(['kept']);
        file_put_contents($outside . '/kept/file', 'kept');
        $directory = $this->create(['home', 'home/.cache']);
        file_put_contents($directory . '/home/.cache/root.json', '{}');
        file_put_contents($directory . '/trusted_root.jsonl', '{}');
        symlink($outside . '/kept', $directory . '/home/link-to-directory');
        symlink($outside . '/kept/file', $directory . '/link-to-file');

        Workspace::remove($directory);

        $this->assertDirectoryDoesNotExist($directory);
        $this->assertSame('kept', file_get_contents($outside . '/kept/file'));
    }

    #[Test]
    public function leavesALinkAFileAndAMissingPathAlone(): void
    {
        $directory = $this->create(['target']);
        file_put_contents($directory . '/file', 'kept');
        symlink($directory . '/target', $directory . '/link');

        Workspace::remove($directory . '/link');
        Workspace::remove($directory . '/file');
        Workspace::remove($directory . '/absent');

        $this->assertTrue(is_link($directory . '/link'));
        $this->assertDirectoryExists($directory . '/target');
        $this->assertSame('kept', file_get_contents($directory . '/file'));
    }

    #[Test]
    public function leavesBehindADirectoryItCannotRead(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every directory.');
        }
        $directory = $this->create(['locked']);
        file_put_contents($directory . '/locked/file', 'kept');
        chmod($directory . '/locked', 0o000);

        try {
            Workspace::remove($directory);
        } finally {
            chmod($directory . '/locked', 0o700);
        }

        $this->assertSame('kept', file_get_contents($directory . '/locked/file'));
    }

    /** @param list<string> $subdirectories */
    private function create(array $subdirectories = []): string
    {
        $directory = Workspace::create('kcode-workspace-test-', $subdirectories);
        $this->assertIsString($directory);
        $this->created[] = $directory;

        return $directory;
    }
}
