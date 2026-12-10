<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\MigrateCommand;
use KaririCode\Devkit\Core\ComposerScriptRewriter;
use KaririCode\Devkit\Core\DevkitConfigWriter;
use KaririCode\Devkit\Core\MigrationDetector;
use KaririCode\Devkit\Core\MigrationService;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * `kcode migrate` on a component laid out like the legacy KaririCode
 * template (kariricode/validator 1.x): .docker/, docker-compose.yml,
 * .env.example, a docker Makefile and QA tools in require-dev.
 */
#[CoversClass(MigrateCommand::class)]
#[CoversClass(MigrationDetector::class)]
#[CoversClass(MigrationService::class)]
#[CoversClass(ComposerScriptRewriter::class)]
#[CoversClass(DevkitConfigWriter::class)]
final class MigrateTest extends KcodeTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->writeComposerJson([
            'name' => 'kariricode/validator',
            'require' => ['php' => '^8.3'],
            'require-dev' => [
                'enlightn/security-checker' => '^2.0',
                'friendsofphp/php-cs-fixer' => '^3.51',
                'mockery/mockery' => '^1.6',
                'phpstan/phpstan' => '^1.10',
                'phpunit/phpunit' => '^11.0',
                'squizlabs/php_codesniffer' => '^3.9',
            ],
            'autoload' => ['psr-4' => ['KaririCode\\Validator\\' => 'src/']],
            'scripts' => [
                'test' => 'vendor/bin/phpunit --testdox',
                'check-style' => 'vendor/bin/phpcs',
                'fix-style' => 'vendor/bin/php-cs-fixer fix',
                'analyse' => 'vendor/bin/phpstan analyse',
            ],
        ]);

        mkdir($this->projectRoot . '/.docker/php', 0o777, true);
        file_put_contents($this->projectRoot . '/.docker/php/Dockerfile', "ARG PHP_VERSION=8.3\nFROM php:\${PHP_VERSION}-alpine\n");
        file_put_contents($this->projectRoot . '/.docker/php/kariricode-php.ini', "[PHP]\nmemory_limit = 256M\n");
        file_put_contents($this->projectRoot . '/docker-compose.yml', "services:\n  php:\n    container_name: kariricode-validator\n");
        file_put_contents($this->projectRoot . '/.env.example', "KARIRI_APP_ENV=develop\nKARIRI_PHP_VERSION=8.3\nKARIRI_PHP_PORT=9003");
        file_put_contents(
            $this->projectRoot . '/Makefile',
            "DC := docker-compose\nEXEC_PHP := \$(DC) exec -T php\n\ntest:\n\t\$(EXEC_PHP) ./vendor/bin/phpunit --testdox\n",
        );
        file_put_contents($this->projectRoot . '/phpunit.xml', '<phpunit/>');
        file_put_contents($this->projectRoot . '/phpcs.xml', '<ruleset/>');
        file_put_contents($this->projectRoot . '/phpinsights.php', '<?php return [];');
        file_put_contents($this->projectRoot . '/.php-cs-fixer.cache', '');
    }

    #[Test]
    public function dryRunReportsEveryCategoryWithoutTouchingFiles(): void
    {
        $before = (string) file_get_contents($this->projectRoot . '/composer.json');

        $result = $this->kcode(['migrate', '--dry-run']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString('Docker scaffolding', $result['stdout']);
        $this->assertStringContainsString("devkit.php 'tools'", $result['stdout']);
        $this->assertStringContainsString('composer.json scripts → kcode', $result['stdout']);
        $this->assertStringContainsString('Dry-run mode', $result['stdout']);
        $this->assertSame($before, file_get_contents($this->projectRoot . '/composer.json'));
        $this->assertDirectoryExists($this->projectRoot . '/.docker');
    }

    #[Test]
    public function migrationLeavesOnlySourceAndKcodeConventions(): void
    {
        $result = $this->kcode(['migrate', '--no-interaction']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

        foreach (['.docker', 'docker-compose.yml', '.env.example', 'Makefile', 'phpunit.xml', 'phpcs.xml', 'phpinsights.php', '.php-cs-fixer.cache'] as $path) {
            $this->assertFileDoesNotExist($this->projectRoot . '/' . $path, "{$path} should be removed");
        }

        /** @var array{require-dev: array<string, string>, scripts: array<string, string>} $composer */
        $composer = json_decode((string) file_get_contents($this->projectRoot . '/composer.json'), true);

        $this->assertSame([], $composer['require-dev']);
        $this->assertSame([
            'test' => 'kcode test --testdox',
            'check-style' => 'kcode cs:fix --check',
            'fix-style' => 'kcode cs:fix',
            'analyse' => 'kcode analyse',
        ], $composer['scripts']);
        $this->assertStringContainsString("'mockery/mockery' => '^1.6'", (string) file_get_contents($this->projectRoot . '/devkit.php'));
        $this->assertStringContainsString('composer update', $result['stdout']);
        $this->assertStringContainsString('kcode up', $result['stdout']);
    }

    #[Test]
    public function keepConfigsPreservesRootToolConfigs(): void
    {
        $result = $this->kcode(['migrate', '--no-interaction', '--keep-configs']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertFileExists($this->projectRoot . '/phpunit.xml');
        $this->assertFileDoesNotExist($this->projectRoot . '/phpcs.xml');
        $this->assertFileDoesNotExist($this->projectRoot . '/.docker');
        $this->assertStringContainsString("'root_configs' => true", (string) file_get_contents($this->projectRoot . '/devkit.php'));
        $this->assertStringContainsString("'mockery/mockery' => '^1.6'", (string) file_get_contents($this->projectRoot . '/devkit.php'));

        // The kept root config is the one kcode now runs PHPUnit with.
        $test = $this->kcode(['test']);

        $this->assertStringContainsString("phpunit --configuration {$this->projectRoot}/phpunit.xml ", $test['stdout']);
    }

    #[Test]
    public function staleRootConfigsAreIgnoredWithoutTheOptIn(): void
    {
        // Same layout as normalizer/validator after the 1.2.0 release: a legacy
        // root config left behind, no root_configs opt-in.
        $result = $this->kcode(['test']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString("phpunit --configuration {$this->projectRoot}/.kcode/phpunit.xml.dist", $result['stdout']);
    }

    #[Test]
    public function migratedComponentRunsThroughKcodeAlone(): void
    {
        $this->kcode(['migrate', '--no-interaction']);

        $result = $this->kcode(['test']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('"mockery/mockery": "^1.6"', (string) file_get_contents($this->projectRoot . '/.kcode/composer.json'));
        $this->assertStringContainsString("phpunit --configuration {$this->projectRoot}/.kcode/phpunit.xml.dist", $result['stdout']);
    }

    #[Test]
    public function secondRunHasNothingLeftToMigrate(): void
    {
        $this->kcode(['migrate', '--no-interaction']);

        $result = $this->kcode(['migrate', '--no-interaction']);

        $this->assertStringContainsString('Nothing to migrate', $result['stdout']);
    }

    #[Test]
    public function reportListsEveryItemUnderItsSection(): void
    {
        $result = $this->kcode(['migrate', '--dry-run']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString(
            "  Found 18 item(s) that kcode replaces:\n\n"
            . "  Docker scaffolding (replaced by kcode up / .kcode/docker/)\n\n"
            . "    ✗ .docker/\n    ✗ docker-compose.yml\n    ✗ .env.example\n    ✗ Makefile\n\n"
            . "  composer.json require-dev (installed into .kcode/vendor/ or superseded)\n\n"
            . "    ✗ phpunit/phpunit: ^11.0\n    ✗ phpstan/phpstan: ^1.10\n    ✗ friendsofphp/php-cs-fixer: ^3.51\n"
            . "    ✗ squizlabs/php_codesniffer: ^3.9\n    ✗ enlightn/security-checker: ^2.0\n\n"
            . "  composer.json require-dev → devkit.php 'tools'\n\n"
            . "    → mockery/mockery: ^1.6\n\n"
            . "  Root-level config files\n\n"
            . "    ✗ phpunit.xml\n    ✗ phpcs.xml\n    ✗ phpinsights.php\n\n"
            . "  Root-level cache paths\n\n"
            . "    ✗ .php-cs-fixer.cache\n\n"
            . "  composer.json scripts → kcode\n\n"
            . "    ~ test: vendor/bin/phpunit --testdox → kcode test --testdox\n"
            . "    ~ check-style: vendor/bin/phpcs → kcode cs:fix --check\n"
            . "    ~ fix-style: vendor/bin/php-cs-fixer fix → kcode cs:fix\n"
            . "    ~ analyse: vendor/bin/phpstan analyse → kcode analyse\n\n",
            $this->plain($result['stdout']),
        );
    }

    #[Test]
    public function declinedStepsChangeNothingAndSayWhatWasKept(): void
    {
        $before = (string) file_get_contents($this->projectRoot . '/composer.json');

        $result = $this->kcode(['migrate'], input: "n\nn\nn\n");

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringEndsWith(
            "? Remove the Docker scaffolding? (kcode up replaces it) [y/N] ⚠ Kept the Docker scaffolding.\n"
            . "? Remove these config files and cache paths? [y/N] ⚠ Skipped file removal.\n"
            . "? Update composer.json (require-dev and scripts)? [y/N] ⚠ Skipped composer.json modification.\n\n"
            . "  Summary\n\n⚠ No changes applied.\n",
            $this->plain($result['stdout']),
        );
        $this->assertSame($before, file_get_contents($this->projectRoot . '/composer.json'));
        $this->assertDirectoryExists($this->projectRoot . '/.docker');
        $this->assertFileExists($this->projectRoot . '/phpunit.xml');
    }

    #[Test]
    public function declinedRootConfigsLeaveDevkitPhpAlone(): void
    {
        $result = $this->kcode(['migrate', '--keep-configs'], input: "n\nn\nn\nn\n");

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringEndsWith(
            "? Set 'root_configs' => true in devkit.php so kcode uses the kept configs? [y/N] "
            . "⚠ Root configs kept but not enabled: kcode keeps using the generated .kcode/ configs.\n\n"
            . "  Summary\n\n⚠ No changes applied.\n",
            $this->plain($result['stdout']),
        );
        $this->assertFileDoesNotExist($this->projectRoot . '/devkit.php');
    }

    #[Test]
    public function summaryCountsTheMigratedItemsAndNamesTheNextSteps(): void
    {
        $result = $this->kcode(['migrate', '--no-interaction']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringEndsWith(
            "✓ Removed 4 Docker file(s)/directory(ies).\n"
            . "✓ Removed 4 file(s)/directory(ies).\n"
            . '✓ Removed 6 package(s) from require-dev: phpunit/phpunit, phpstan/phpstan, friendsofphp/php-cs-fixer, '
            . "squizlabs/php_codesniffer, enlightn/security-checker, mockery/mockery\n"
            . "✓ Listed in devkit.php 'tools': mockery/mockery\n"
            . "✓ Rewrote composer script(s): test, check-style, fix-style, analyse\n\n"
            . "  Summary\n\n✓ 18 item(s) migrated.\n\n  Next steps:\n"
            . "    composer update   drop the removed packages from composer.lock and vendor/\n"
            . "    kcode quality     provisions .kcode/ and runs the full pipeline\n"
            . "    kcode up          starts the shared PHP container (.kcode/docker/)\n",
            $this->plain($result['stdout']),
        );
    }

    #[Test]
    public function printsItsUsageAndPurposeWithoutTouchingFiles(): void
    {
        $result = $this->kcode(['migrate', '--help']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame(
            "Usage: kcode migrate [--dry-run] [--no-interaction] [--keep-configs]\n\n"
            . "Remove Docker scaffolding, QA tools in require-dev and root configs (--keep-configs)\n",
            $result['stdout'],
        );
        $this->assertDirectoryExists($this->projectRoot . '/.docker');
        $this->assertFileDoesNotExist($this->projectRoot . '/devkit.php');
    }

    #[Test]
    public function keepConfigsWithNothingElseToMigrateOnlyEnablesRootConfigs(): void
    {
        $this->leaveOnlyTheRootConfig();
        $before = (string) file_get_contents($this->projectRoot . '/composer.json');

        $result = $this->kcode(['migrate', '--no-interaction', '--keep-configs']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        // Nothing is replaced, so there is no list of items, and no other step asks or reports.
        $this->assertStringNotContainsString('item(s) that kcode replaces', $result['stdout']);
        $this->assertStringEndsWith(
            "  Root tool configs kept — devkit.php → 'root_configs' => true\n\n"
            . "    ✓ phpunit.xml\n\n"
            . "✓ devkit.php: 'root_configs' => true — kcode runs the tools with the root configs.\n\n"
            . "  Summary\n\n✓ 1 item(s) migrated.\n\n  Next steps:\n"
            . "    kcode quality     provisions .kcode/ and runs the full pipeline\n",
            $this->plain($result['stdout']),
        );
        $this->assertStringContainsString("'root_configs' => true", (string) file_get_contents($this->projectRoot . '/devkit.php'));
        $this->assertSame($before, file_get_contents($this->projectRoot . '/composer.json'));
        $this->assertFileExists($this->projectRoot . '/phpunit.xml');
    }

    #[Test]
    public function leavesRootConfigsTheProjectTurnedOffToTheUser(): void
    {
        $this->leaveOnlyTheRootConfig();
        $devkit = "<?php\n\nreturn [\n    'root_configs' => false,\n];\n";
        file_put_contents($this->projectRoot . '/devkit.php', $devkit);

        $result = $this->kcode(['migrate', '--no-interaction', '--keep-configs']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringEndsWith(
            "⚠ Could not update devkit.php — add 'root_configs' => true yourself.\n\n  Summary\n\n⚠ No changes applied.\n",
            $this->plain($result['stdout']),
        );
        $this->assertSame($devkit, file_get_contents($this->projectRoot . '/devkit.php'));
    }

    #[Test]
    public function leavesAPackageToTheUserWhenDevkitPhpAlreadyListsTools(): void
    {
        $devkit = "<?php\n\nreturn [\n    'tools' => ['infection/infection' => '^0.29'],\n];\n";
        file_put_contents($this->projectRoot . '/devkit.php', $devkit);

        $result = $this->kcode(['migrate', '--no-interaction']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringEndsWith(
            '✓ Removed 5 package(s) from require-dev: phpunit/phpunit, phpstan/phpstan, friendsofphp/php-cs-fixer, '
            . "squizlabs/php_codesniffer, enlightn/security-checker\n"
            . "⚠ devkit.php already defines 'tools' — add these and remove them from require-dev yourself:\n"
            . "    'mockery/mockery' => '^1.6',\n"
            . "✓ Rewrote composer script(s): test, check-style, fix-style, analyse\n\n"
            . "  Summary\n\n✓ 17 item(s) migrated.\n\n  Next steps:\n"
            . "    composer update   drop the removed packages from composer.lock and vendor/\n"
            . "    kcode quality     provisions .kcode/ and runs the full pipeline\n"
            . "    kcode up          starts the shared PHP container (.kcode/docker/)\n",
            $this->plain($result['stdout']),
        );
        $this->assertSame($devkit, file_get_contents($this->projectRoot . '/devkit.php'));
        /** @var array{require-dev: array<string, string>} $composer */
        $composer = json_decode((string) file_get_contents($this->projectRoot . '/composer.json'), true);
        // The package stays in require-dev until the user lists it in devkit.php.
        $this->assertSame(['mockery/mockery' => '^1.6'], $composer['require-dev']);
    }

    /** Reduce the legacy layout to one root tool config: no Docker scaffolding, QA tool, script, other config or cache path. */
    private function leaveOnlyTheRootConfig(): void
    {
        $this->writeComposerJson([
            'name' => 'kariricode/validator',
            'require' => ['php' => '^8.3'],
            'autoload' => ['psr-4' => ['KaririCode\\Validator\\' => 'src/']],
        ]);
        foreach (['.docker/php/Dockerfile', '.docker/php/kariricode-php.ini', 'docker-compose.yml', '.env.example', 'Makefile', 'phpcs.xml', 'phpinsights.php', '.php-cs-fixer.cache'] as $file) {
            unlink($this->projectRoot . '/' . $file);
        }
        rmdir($this->projectRoot . '/.docker/php');
        rmdir($this->projectRoot . '/.docker');
    }

    /** The output without its colour codes. */
    private function plain(string $output): string
    {
        return (string) preg_replace('/\e\[[0-9;]*m/', '', $output);
    }
}
