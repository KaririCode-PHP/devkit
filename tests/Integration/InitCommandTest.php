<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\InitCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * What `kcode init` reports beyond generating `.kcode/`: the `devkit.php` it scaffolds with `--config`, a
 * failed install and a lock it cannot pin, and the root tool configs it finds. ProvisioningTest covers the
 * install itself and `.gitignore`.
 */
#[CoversClass(InitCommand::class)]
final class InitCommandTest extends KcodeTestCase
{
    #[Test]
    public function printsItsUsageAndDescription(): void
    {
        $this->assertSame(
            "Usage: kcode init [--config] [--lock] [--skip-install]\n\n"
            . "Generate .kcode/ and install the toolchain (--config, --lock, --skip-install)\n",
            $this->kcode(['init', '--help'])['stdout'],
        );
    }

    #[Test]
    public function scaffoldsADevkitPhpThatOverridesNothingAndNeverReplacesOne(): void
    {
        $devkitPhp = $this->projectRoot . '/devkit.php';

        $result = $this->kcode(['init', '--skip-install', '--config']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringEndsWith(
            "✓ Scaffolded devkit.php in project root.\n  Edit it, then run kcode init to regenerate configs.\n",
            $this->plain($result['stdout']),
        );
        $this->assertStringStartsWith("<?php\n\ndeclare(strict_types=1);\n", (string) file_get_contents($devkitPhp));
        // Every key of the scaffold is commented out.
        $this->assertSame([], require $devkitPhp);

        file_put_contents($devkitPhp, "<?php return ['phpstan_level' => 8];\n");
        $again = $this->kcode(['init', '--skip-install', '--config']);

        $this->assertSame(0, $again['exitCode'], $again['stdout'] . $again['stderr']);
        $this->assertStringEndsWith("⚠ devkit.php already exists — skipping scaffold.\n", $this->plain($again['stdout']));
        $this->assertSame("<?php return ['phpstan_level' => 8];\n", file_get_contents($devkitPhp));
    }

    #[Test]
    public function saysWhichFileItCouldNotWrite(): void
    {
        mkdir($this->projectRoot . '/.kcode/phpstan.neon', 0o777, true);
        $result = $this->kcode(['init', '--skip-install', '--config']);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringNotContainsString('Generated', $result['stdout']);
        $this->assertSame("✗ Cannot write to \"{$this->projectRoot}/.kcode/phpstan.neon\". Check filesystem permissions.\n", $result['stderr']);
        $this->assertFileDoesNotExist($this->projectRoot . '/devkit.php');

        rmdir($this->projectRoot . '/.kcode/phpstan.neon');
        symlink($this->projectRoot . '/absent/devkit.php', $this->projectRoot . '/devkit.php');
        $scaffold = $this->kcode(['init', '--skip-install', '--config']);

        $this->assertSame(1, $scaffold['exitCode'], $scaffold['stdout'] . $scaffold['stderr']);
        $this->assertStringNotContainsString('Scaffolded', $scaffold['stdout']);
        $this->assertSame("✗ Cannot write to \"{$this->projectRoot}/devkit.php\". Check filesystem permissions.\n", $scaffold['stderr']);
    }

    /** The scaffold documents the settings, so each value it shows as a default has to be the one kcode uses. */
    #[Test]
    public function theScaffoldShowsTheDefaultLevelsAndTools(): void
    {
        $files = ['composer.json', 'phpstan.neon', 'psalm.xml'];
        $generated = fn(): array => array_map(fn(string $file): string => (string) file_get_contents($this->projectRoot . '/.kcode/' . $file), $files);
        $this->kcode(['init', '--skip-install', '--config']);
        $defaults = $generated();
        $devkitPhp = $this->projectRoot . '/devkit.php';
        $scaffold = (string) file_get_contents($devkitPhp);
        $this->assertStringContainsString('0–10, the highest is the strictest (default: 9)', $scaffold);
        $this->assertStringContainsString('1–8, the lowest is the strictest (default: 3)', $scaffold);

        // Enable the settings, which the scaffold comments out, and keep the ones whose defaults no project changes.
        file_put_contents($this->projectRoot . '/enabled.php', preg_replace('~^    // (?!──)~m', '    ', $scaffold));
        $shown = array_intersect_key(require $this->projectRoot . '/enabled.php', array_flip(['phpstan_level', 'psalm_level', 'tools']));
        $this->assertCount(3, $shown);
        file_put_contents($devkitPhp, '<?php return ' . var_export($shown, true) . ';');
        $result = $this->kcode(['init', '--skip-install']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame($defaults, $generated());
    }

    #[Test]
    public function exitsWithTheExitCodeOfAFailedInstallAndSaysHowToRetryIt(): void
    {
        $result = $this->kcode(['init'], null, ['COMPOSER_BINARY' => $this->composer('exit 3')]);

        $this->assertSame(3, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $output = $this->plain($result['stdout']);
        $this->assertStringEndsWith(
            "⚠ composer install failed (exit 3). Run manually:\n"
            . "  composer install --working-dir={$this->projectRoot}/.kcode --no-interaction\n",
            $output,
        );
        $this->assertStringNotContainsString('Dev tools installed', $output);
    }

    #[Test]
    public function warnsThatItCannotPinAToolchainThatHasNoLock(): void
    {
        $result = $this->kcode(['init', '--lock'], null, ['COMPOSER_BINARY' => $this->composer('exit 0')]);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringEndsWith(
            "✓ Dev tools installed in .kcode/vendor/bin/\n⚠ Could not write devkit.lock: .kcode/composer.lock not found.\n",
            $this->plain($result['stdout']),
        );
        $this->assertFileDoesNotExist($this->projectRoot . '/devkit.lock');
    }

    #[Test]
    public function reportsRootToolConfigsAsRedundantUnlessTheProjectUsesThem(): void
    {
        touch($this->projectRoot . '/phpunit.xml.dist');
        touch($this->projectRoot . '/phpstan.neon');

        $redundant = $this->plain($this->kcode(['init', '--skip-install'])['stdout']);

        $this->assertStringEndsWith(
            "⚠ Found 2 redundant item(s) that kcode replaces.\n  Run kcode migrate to review and clean up.\n",
            $redundant,
        );
        $this->assertStringNotContainsString('Root configs in use', $redundant);

        file_put_contents($this->projectRoot . '/devkit.php', "<?php return ['root_configs' => true];\n");
        $inUse = $this->plain($this->kcode(['init', '--skip-install'])['stdout']);

        $this->assertStringEndsWith("✓ Root configs in use (root_configs): phpunit.xml.dist, phpstan.neon\n", $inUse);
        $this->assertStringNotContainsString('redundant', $inUse);
    }

    #[Test]
    public function generatesTheToolchainAndNamesTheFileThatHidesItsHint(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        touch($this->projectRoot . '/Makefile');
        chmod($this->projectRoot . '/Makefile', 0o000);

        $result = $this->kcode(['init', '--skip-install']);

        $this->assertSame([0, ''], [$result['exitCode'], $result['stderr']]);
        $this->assertStringEndsWith(
            "⚠ Cannot read \"{$this->projectRoot}/Makefile\". Check filesystem permissions.\n",
            $this->plain($result['stdout']),
        );
        $this->assertFileExists($this->projectRoot . '/.kcode/phpstan.neon');
    }

    /** A stand-in Composer that installs nothing and runs a shell script body; returns its path. */
    private function composer(string $body): string
    {
        $path = \dirname($this->projectRoot) . '/bin/composer-stand-in';
        file_put_contents($path, "#!/bin/sh\n{$body}\n");
        chmod($path, 0o755);

        return $path;
    }

    /** The text of an output without its terminal colors. */
    private function plain(string $output): string
    {
        return (string) preg_replace('/\e\[[0-9;]*m/', '', $output);
    }
}
