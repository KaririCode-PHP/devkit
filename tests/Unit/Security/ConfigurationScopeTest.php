<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\ConfigurationScope;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfigurationScope::class)]
final class ConfigurationScopeTest extends TestCase
{
    private string $root = '';

    #[Override]
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/kcode-configuration-scope-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0o700);
        $this->root = (string) realpath($this->root);
        $this->write('composer.json', '{}');
    }

    #[Override]
    protected function tearDown(): void
    {
        exec('chmod -R u+rwx ' . escapeshellarg($this->root) . ' && rm -rf ' . escapeshellarg($this->root));
    }

    #[Test]
    public function listsTheConfigurationFilesOfTheProjectInByteOrder(): void
    {
        $selected = [
            '.github/workflows/ci.yml', '.github/workflows/release.yaml', 'Dockerfile', 'build/Containerfile', 'build/Containerfile.ci',
            'composer.json', 'docker/app.Dockerfile', 'docker/dockerfile', 'docker/php/Dockerfile.prod', 'docker/php/conf.d/app.ini',
            'docker/worker.dockerfile', 'php.ini', 'public/.user.ini',
        ];
        $other = [
            '.github/dependabot.yml', '.github/workflows/nested/job.yml', '.github/workflows/notes.md', 'workflows/ci.yml',
            'packages/library/composer.json', 'composer.lock', 'docker/Dockerfiles.md', 'docker/compose.yaml', 'docker/Dockerfile-old',
            'docker/dockerfile.md', 'docker/.dockerfile', 'docker/php/php.ini-development', 'docker/php/.ini', 'docker/php/ini', 'src/Page.php',
        ];
        foreach ([...$selected, ...$other] as $file) {
            $this->write($file);
        }
        $scope = new ConfigurationScope($this->root);

        $this->assertNull($scope->refusal());
        $this->assertSame($selected, $scope->files());
    }

    #[Test]
    public function leavesDependenciesToolFilesAndGitDataOut(): void
    {
        foreach (['vendor/acme/tool/Dockerfile', 'packages/library/vendor/acme/php.ini', 'node_modules/module/Dockerfile', '.git/hooks/php.ini', '.kcode/vendor/acme/tool/php.ini', 'tools/.kcode/Dockerfile'] as $file) {
            $this->write($file);
        }
        $this->write('docker/php.ini');

        $this->assertSame(['composer.json', 'docker/php.ini'], new ConfigurationScope($this->root)->files());
    }

    #[Test]
    public function leavesSymbolicLinksOutOfTheScope(): void
    {
        $this->write('elsewhere/Dockerfile');
        $outside = $this->root . '-outside';
        mkdir($outside);
        file_put_contents($outside . '/php.ini', '');

        try {
            symlink($outside, $this->root . '/linked-directory');
            symlink($outside . '/php.ini', $this->root . '/linked.ini');
            symlink($this->root . '/elsewhere/Dockerfile', $this->root . '/Dockerfile');

            $this->assertSame(['composer.json', 'elsewhere/Dockerfile'], new ConfigurationScope($this->root)->files());
        } finally {
            exec('rm -rf ' . escapeshellarg($outside));
        }
    }

    #[Test]
    public function listsTheFilesOnceWhenItIsCreated(): void
    {
        $scope = new ConfigurationScope($this->root);
        $this->write('Dockerfile');

        $this->assertSame(['composer.json'], $scope->files());
        $this->assertSame(['Dockerfile', 'composer.json'], new ConfigurationScope($this->root)->files());
    }

    #[Test]
    #[DataProvider('unsupportedNames')]
    public function refusesAConfigurationFileWithANameItCannotReport(string $file): void
    {
        $this->write($file);
        $scope = new ConfigurationScope($this->root);

        $this->assertSame('A configuration file has a name outside the characters A-Z a-z 0-9 . _ + @ - or starts with a hyphen.', $scope->refusal());
        $this->assertSame([], $scope->files());
    }

    /** @return iterable<string, array{string}> */
    public static function unsupportedNames(): iterable
    {
        yield 'space in a directory name' => ['docker files/Dockerfile'];
        yield 'space in the file name' => ['docker/php 8.ini'];
        yield 'name read as an option' => ['-config.ini'];
        yield 'shell metacharacter' => ['docker/$(id).ini'];
        yield 'line break' => ["docker/a\nb.ini"];
        yield 'character outside ASCII' => ['docker/configuração.ini'];
    }

    #[Test]
    public function acceptsUnsupportedNamesOutsideItsSelection(): void
    {
        $this->write('docs/release notes.md');
        $this->write('-notes.txt');

        $this->assertSame(['composer.json'], new ConfigurationScope($this->root)->files());
    }

    #[Test]
    public function refusesAProjectWithoutAConfigurationFile(): void
    {
        unlink($this->root . '/composer.json');
        $this->write('src/Page.php');

        $this->assertSame('No configuration file was found in the project.', new ConfigurationScope($this->root)->refusal());
    }

    #[Test]
    public function refusesARootThatIsNotACanonicalDirectory(): void
    {
        symlink($this->root, $this->root . '-link');

        try {
            foreach ([$this->root . '/missing', $this->root . '/composer.json', $this->root . '/', $this->root . '-link', ''] as $root) {
                $scope = new ConfigurationScope($root);

                $this->assertSame('The project root is missing or is not a canonical directory.', $scope->refusal(), $root);
                $this->assertSame([], $scope->files());
            }
        } finally {
            unlink($this->root . '-link');
        }
    }

    #[Test]
    public function refusesADirectoryItCannotRead(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every directory.');
        }
        $this->write('docker/php/php.ini');
        chmod($this->root . '/docker/php', 0o000);

        $this->assertSame('A project directory cannot be read.', new ConfigurationScope($this->root)->refusal());
    }

    #[Test]
    public function refusesMoreFilesThanItsBudget(): void
    {
        mkdir($this->root . '/many');
        for ($index = 1; $index <= 20_000; ++$index) {
            touch($this->root . '/many/' . $index . '.ini');
        }

        $this->assertSame('The project holds more than 20000 configuration files.', new ConfigurationScope($this->root)->refusal());
        unlink($this->root . '/many/1.ini');
        $this->assertCount(20_000, new ConfigurationScope($this->root)->files());
    }

    private function write(string $file, string $content = ''): void
    {
        $path = $this->root . '/' . $file;
        if (! is_dir(\dirname($path))) {
            mkdir(\dirname($path), 0o700, true);
        }
        file_put_contents($path, $content);
    }
}
