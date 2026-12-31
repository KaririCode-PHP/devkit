<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\CleanCommand;
use KaririCode\Devkit\Command\InitCommand;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\ToolchainState;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * A global kcode provisions `.kcode/` on demand inside KaririCode components.
 */
#[CoversClass(Devkit::class)]
#[CoversClass(ToolchainState::class)]
#[CoversClass(InitCommand::class)]
#[CoversClass(CleanCommand::class)]
final class ProvisioningTest extends KcodeTestCase
{
    #[Test]
    public function firstToolCommandProvisionsTheWholeToolchain(): void
    {
        $result = $this->kcode(['test']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('Generated', $result['stdout']);
        $this->assertStringContainsString('Installing the toolchain into .kcode/vendor/', $result['stdout']);
        $this->assertStringContainsString('Installing project dependencies', $result['stdout']);
        $this->assertStringContainsString("install --working-dir={$this->projectRoot}/.kcode ", $this->composerCalls());
        $this->assertStringContainsString("install --working-dir={$this->projectRoot} --no-interaction", $this->composerCalls());
        $this->assertFileExists($this->projectRoot . '/.kcode/phpunit.xml.dist');
        $this->assertFileExists($this->projectRoot . '/.kcode/state.json');
        // The stub phpunit received the generated configuration.
        $this->assertStringContainsString("phpunit --configuration {$this->projectRoot}/.kcode/phpunit.xml.dist", $result['stdout']);
        $this->assertStringContainsString('.kcode/', (string) file_get_contents($this->projectRoot . '/.gitignore'));
    }

    #[Test]
    public function initSaysWhatItChangedInGitIgnore(): void
    {
        file_put_contents($this->projectRoot . '/.gitignore', "vendor/\n.kcode/build/\n");

        $first = $this->kcode(['init', '--skip-install']);

        $this->assertSame(0, $first['exitCode'], $first['stdout'] . $first['stderr']);
        $this->assertStringContainsString('.kcode/build/ replaced by .kcode/ in .gitignore', $first['stdout']);
        $this->assertSame("vendor/\n.kcode/\n", file_get_contents($this->projectRoot . '/.gitignore'));

        $second = $this->kcode(['init', '--skip-install']);

        $this->assertSame(0, $second['exitCode'], $second['stdout'] . $second['stderr']);
        $this->assertStringNotContainsString('.gitignore', $second['stdout']);
    }

    #[Test]
    public function provisionedToolchainIsReusedOnTheNextRun(): void
    {
        $this->kcode(['test']);
        unlink($this->composerLog);

        $result = $this->kcode(['analyse']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $this->composerCalls());
        $this->assertStringNotContainsString('Generated', $result['stdout']);
    }

    #[Test]
    public function provisioningWorksFromASubdirectory(): void
    {
        $result = $this->kcode(['test'], $this->projectRoot . '/tests/Unit');

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertDirectoryExists($this->projectRoot . '/.kcode/vendor/bin');
        $this->assertDirectoryDoesNotExist($this->projectRoot . '/tests/Unit/.kcode');
    }

    #[Test]
    public function editingDevkitConfigRegeneratesConfigsOnly(): void
    {
        $this->kcode(['test']);
        unlink($this->composerLog);
        file_put_contents($this->projectRoot . '/devkit.php', "<?php return ['phpstan_level' => 8];");

        $result = $this->kcode(['analyse']);

        $this->assertStringContainsString('Generated', $result['stdout']);
        $this->assertStringContainsString('level: 8', (string) file_get_contents($this->projectRoot . '/.kcode/phpstan.neon'));
        $this->assertSame('', $this->composerCalls(), 'The tool manifest did not change: no reinstall.');
    }

    #[Test]
    public function changingToolConstraintsReinstallsAndDropsTheStaleLock(): void
    {
        $this->kcode(['test']);
        unlink($this->composerLog);
        file_put_contents($this->projectRoot . '/.kcode/composer.lock', '{"stale": true}');
        file_put_contents($this->projectRoot . '/devkit.php', "<?php return ['tools' => ['mockery/mockery' => '^1.6']];");

        $result = $this->kcode(['test']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('Installing the toolchain', $result['stdout']);
        $this->assertStringContainsString('"mockery/mockery": "^1.6"', (string) file_get_contents($this->projectRoot . '/.kcode/composer.json'));
        $this->assertStringNotContainsString('stale', (string) file_get_contents($this->projectRoot . '/.kcode/composer.lock'));
    }

    #[Test]
    public function committedDevkitLockPinsTheToolchain(): void
    {
        file_put_contents($this->projectRoot . '/devkit.lock', '{"pinned": true}');

        $this->kcode(['test']);

        $this->assertSame('{"pinned": true}', file_get_contents($this->projectRoot . '/.kcode/composer.lock'));
    }

    #[Test]
    public function aDevkitLockThatCannotBeReadIsNotTakenForAbsent(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        file_put_contents($this->projectRoot . '/devkit.lock', '{"pinned": true}');
        chmod($this->projectRoot . '/devkit.lock', 0o000);

        $result = $this->kcode(['test']);

        $this->assertSame(
            [2, "✗ Cannot read \"{$this->projectRoot}/devkit.lock\". Check filesystem permissions.\n"],
            [$result['exitCode'], $result['stderr']],
        );
        $this->assertSame('', $this->composerCalls());
    }

    #[Test]
    public function aToolchainThatCannotBeSeenIsNotTakenForAbsent(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser searches every directory and runs every tool.');
        }
        $this->kcode(['test']);
        $bin = $this->projectRoot . '/.kcode/vendor/bin';
        foreach ([[$this->projectRoot . '/.kcode'], [$bin . '/phpstan', $bin . '/phpunit']] as $closed) {
            array_map(static fn(string $path): bool => chmod($path, 0o000), $closed);
            // Without the preparation that would stop first, analyse skips a tool that is not installed, and passes.
            $results = array_map(fn(array $command): array => $this->kcode($command, environment: ['KCODE_NO_PROVISION' => '1']), ['phpstan' => ['analyse'], 'phpunit' => ['run', 'phpunit']]);
            array_map(static fn(string $path): bool => chmod($path, 0o700), $closed);

            foreach ($results as $tool => $result) {
                $this->assertSame(
                    [2, "✗ Cannot read \"{$bin}/{$tool}\". Check filesystem permissions.\n"],
                    [$result['exitCode'], $result['stderr']],
                    $result['stdout'],
                );
            }
        }
    }

    #[Test]
    public function saysThatItProvisionsWithoutTheLockItCouldNotTake(): void
    {
        mkdir($this->projectRoot . '/.kcode/.provision.lock', recursive: true);

        $result = $this->kcode(['test']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString(
            "Cannot write to \"{$this->projectRoot}/.kcode/.provision.lock\": another kcode can provision at the same time.\n",
            $result['stdout'],
        );
        $this->assertStringContainsString('Installing the toolchain into .kcode/vendor/', $result['stdout']);
    }

    #[Test]
    public function initWithLockWritesDevkitLock(): void
    {
        $result = $this->kcode(['init', '--lock']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertFileEquals($this->projectRoot . '/.kcode/composer.lock', $this->projectRoot . '/devkit.lock');
        $this->assertStringContainsString('Pinned tool versions in devkit.lock', $result['stdout']);
    }

    #[Test]
    public function thirdPartyProjectsAreNotProvisionedAutomatically(): void
    {
        $this->writeComposerJson(['name' => 'acme/library']);

        $result = $this->kcode(['test']);

        $this->assertSame('', $this->composerCalls());
        $this->assertDirectoryDoesNotExist($this->projectRoot . '/.kcode');
        $this->assertStringContainsString('run "kcode init"', $result['stdout']);
    }

    #[Test]
    public function devkitConfigOptsAThirdPartyProjectIn(): void
    {
        $this->writeComposerJson(['name' => 'acme/library']);
        file_put_contents($this->projectRoot . '/devkit.php', '<?php return [];');

        $this->kcode(['test']);

        $this->assertStringContainsString('install --working-dir=', $this->composerCalls());
    }

    #[Test]
    public function externalLockEnablesTheSameProvisioningLifecycle(): void
    {
        $this->writeComposerJson(['name' => 'acme/library', 'require' => ['php' => '^8.4']]);
        file_put_contents($this->projectRoot . '/devkit.lock', '{"pinned": true}');

        $result = $this->kcode(['test']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('Installing the toolchain', $result['stdout']);
        $this->assertStringNotContainsString('src/Contract', (string) file_get_contents($this->projectRoot . '/.kcode/phpstan.neon'));
        $this->assertStringNotContainsString('withPhpSets(php84: true)', (string) file_get_contents($this->projectRoot . '/.kcode/rector.php'));
    }

    #[Test]
    public function explicitOptOutWinsEvenForAnExistingLegacyProject(): void
    {
        $this->kcode(['test']);
        unlink($this->composerLog);
        file_put_contents($this->projectRoot . '/devkit.php', "<?php return ['auto_provision' => false];");

        $this->kcode(['test']);

        $this->assertSame('', $this->composerCalls());
    }

    #[Test]
    public function provisioningCanBeDisabled(): void
    {
        $result = $this->kcode(['test'], environment: ['KCODE_NO_PROVISION' => '1']);

        $this->assertSame('', $this->composerCalls());
        $this->assertNotSame(0, $result['exitCode']);
    }

    /** @param list<string> $command */
    #[Test]
    #[DataProvider('mistypedSwitches')]
    public function aMistypedSwitchStopsTheRunInsteadOfChoosingAMode(string $variable, array $command): void
    {
        $result = $this->kcode($command, environment: [$variable => 'ture']);

        $this->assertSame("✗ Invalid {$variable}: Expected 1, true, yes, on, 0, false, no or off.\n", $result['stderr']);
        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $this->composerCalls());
        $this->assertSame('', $this->dockerCalls());
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function mistypedSwitches(): iterable
    {
        foreach (['KCODE_DOCKER', 'KCODE_NO_PROVISION'] as $variable) {
            yield $variable . ', a command that provisions' => [$variable, ['test']];
            yield $variable . ', a command that does not' => [$variable, ['secret:scan']];
            yield $variable . ', a decision' => [$variable, ['assure', '--profile=fast']];
        }
    }

    #[Test]
    public function dockerModeInstallsTheToolchainInsideTheContainer(): void
    {
        $this->kcode(['test', '--docker']);

        $calls = $this->dockerCalls();

        $this->assertSame('', $this->composerCalls(), 'Host composer must not run in Docker mode.');
        $this->assertStringContainsString('up --detach --wait', $calls);
        $this->assertStringContainsString(
            "{$this->execOptions()} composer install --working-dir={$this->projectRoot}/.kcode",
            $calls,
        );
    }

    #[Test]
    public function cleanEmptiesTheBuildDirectoryAndKeepsTheToolchain(): void
    {
        $this->kcode(['test']);
        mkdir($this->projectRoot . '/.kcode/build/coverage');
        file_put_contents($this->projectRoot . '/.kcode/build/coverage/index.html', '<html></html>');

        $result = $this->kcode(['clean']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('Build directory cleaned: .kcode/build/', $result['stdout']);
        $this->assertSame(['.', '..'], scandir($this->projectRoot . '/.kcode/build'));
        $this->assertFileExists($this->projectRoot . '/.kcode/phpunit.xml.dist');
        $this->assertDirectoryExists($this->projectRoot . '/.kcode/vendor/bin');
    }

    #[Test]
    public function cleanAllRemovesTheWholeKcodeDirectory(): void
    {
        $this->kcode(['test']);

        $result = $this->kcode(['clean', '--all']);

        $this->assertSame(0, $result['exitCode']);
        $this->assertDirectoryDoesNotExist($this->projectRoot . '/.kcode');
    }

    #[Test]
    public function versionReportsTheReleaseUnderDevelopment(): void
    {
        $result = $this->kcode(['--version']);

        $changelog = (string) file_get_contents(\dirname(__DIR__, 2) . '/CHANGELOG.md');
        $matches = [];
        $this->assertSame(1, preg_match('/^## \[([0-9]+\.[0-9]+\.[0-9]+)\]/m', $changelog, $matches));
        $this->assertSame($matches[1], Devkit::version());
        $this->assertSame(0, $result['exitCode']);
        $this->assertStringContainsString('KaririCode Devkit', $result['stdout']);
        $this->assertStringContainsString(Devkit::version(), $result['stdout']);
    }
}
