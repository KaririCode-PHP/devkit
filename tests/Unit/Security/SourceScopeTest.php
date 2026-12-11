<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\SourceScope;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SourceScope::class)]
final class SourceScopeTest extends TestCase
{
    private string $root = '';

    #[Override]
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/kcode-source-scope-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/src/Domain', 0o700, true);
        mkdir($this->root . '/lib', 0o700);
        file_put_contents($this->root . '/src/Zeta.php', '<?php');
        file_put_contents($this->root . '/src/Domain/Alpha.php', '<?php');
        file_put_contents($this->root . '/lib/helper.php', '<?php');
    }

    #[Override]
    protected function tearDown(): void
    {
        exec('chmod -R u+rwx ' . escapeshellarg($this->root) . ' && rm -rf ' . escapeshellarg($this->root));
    }

    #[Test]
    public function listsThePhpFilesOfTheDeclaredDirectoriesInByteOrder(): void
    {
        file_put_contents($this->root . '/src/notes.txt', 'text');
        file_put_contents($this->root . '/src/template.phtml', '<?php');
        file_put_contents($this->root . '/outside.php', '<?php');
        $scope = new SourceScope($this->root, ['src', 'lib']);

        $this->assertNull($scope->refusal());
        $this->assertSame(['lib/helper.php', 'src/Domain/Alpha.php', 'src/Zeta.php'], $scope->files());
        $this->assertSame(['src/Domain/Alpha.php'], new SourceScope($this->root, ['src/Domain'])->files());
    }

    #[Group('fail-closed')]
    #[Test]
    public function leavesSymbolicLinksOutOfTheScope(): void
    {
        mkdir($this->root . '/elsewhere');
        file_put_contents($this->root . '/elsewhere/Linked.php', '<?php');
        symlink($this->root . '/elsewhere', $this->root . '/src/linked-directory');
        symlink($this->root . '/elsewhere/Linked.php', $this->root . '/src/LinkedFile.php');

        $this->assertSame(['src/Domain/Alpha.php', 'src/Zeta.php'], new SourceScope($this->root, ['src'])->files());
    }

    /** @param list<string> $directories */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('unusableDirectories')]
    public function refusesDirectoriesItCannotEstablish(array $directories, string $reason): void
    {
        symlink($this->root . '/src', $this->root . '/link');
        mkdir($this->root . '/empty');
        mkdir($this->root . '/-option');
        file_put_contents($this->root . '/-option/A.php', '<?php');
        mkdir($this->root . '/with space');
        $scope = new SourceScope($this->root, $directories);

        $this->assertSame($reason, $scope->refusal());
        $this->assertSame([], $scope->files());
    }

    /** @return iterable<string, array{list<string>, string}> */
    public static function unusableDirectories(): iterable
    {
        $unusable = 'A declared source directory is missing, is a symbolic link or has an unsupported name.';

        yield 'none declared' => [[], 'The project declares no source directory.'];
        yield 'missing' => [['src', 'missing'], $unusable];
        yield 'file instead of a directory' => [['src/Zeta.php'], $unusable];
        yield 'symbolic link' => [['link'], $unusable];
        yield 'parent traversal' => [['src/../lib'], $unusable];
        yield 'current directory' => [['.'], $unusable];
        yield 'absolute path' => [['/etc'], $unusable];
        yield 'name read as an option' => [['-option'], $unusable];
        yield 'unsupported character' => [['with space'], $unusable];
        yield 'no PHP file' => [['empty'], 'No PHP file was found in the declared source directories.'];
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesADirectoryItCannotRead(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every directory.');
        }
        chmod($this->root . '/src/Domain', 0o000);

        $this->assertSame('A declared source directory cannot be read.', new SourceScope($this->root, ['src'])->refusal());
    }

    #[Group('fail-closed')]
    #[Test]
    public function refusesMoreFilesThanItsBudget(): void
    {
        mkdir($this->root . '/many');
        for ($index = 0; $index <= 20_000; ++$index) {
            touch($this->root . '/many/' . $index . '.php');
        }

        $this->assertSame('The declared source directories hold more than 20000 PHP files.', new SourceScope($this->root, ['many'])->refusal());
        unlink($this->root . '/many/0.php');
        $this->assertCount(20_000, new SourceScope($this->root, ['many'])->files());
    }

    #[Test]
    public function countsAFileOnceAndTheFilesOfAllDirectoriesTogether(): void
    {
        $this->assertSame(['src/Domain/Alpha.php', 'src/Zeta.php'], new SourceScope($this->root, ['src', 'src/Domain'])->files());

        foreach (['first', 'second'] as $directory) {
            mkdir($this->root . '/' . $directory);
            for ($index = 0; $index < 10_000; ++$index) {
                touch($this->root . '/' . $directory . '/' . $index . '.php');
            }
        }
        $this->assertCount(20_000, new SourceScope($this->root, ['first', 'second', 'first'])->files());
        $this->assertSame('The declared source directories hold more than 20000 PHP files.', new SourceScope($this->root, ['first', 'lib', 'second'])->refusal());
    }
}
