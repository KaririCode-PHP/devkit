<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use const DIRECTORY_SEPARATOR;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DevkitConfig;
use KaririCode\Devkit\Core\GitIgnoreChange;
use KaririCode\Devkit\Core\MigrationDetector;
use KaririCode\Devkit\Core\ProjectContext;
use KaririCode\Devkit\Core\ProjectFiles;
use KaririCode\Devkit\Core\ToolsPin;
use KaririCode\Devkit\Exception\UnreadableProjectFileException;
use Override;

use const PHP_EOL;

/**
 * Sets up a project for kcode: generates the files of `.kcode/` and installs the tools.
 *
 * On `kcode init`, writes all tool configs (phpunit.xml.dist, phpstan.neon, etc.)
 * to `.kcode/` via the registered generators, then runs `composer install
 * --working-dir=.kcode/` to install the tool binaries into `.kcode/vendor/bin/`.
 *
 * Flags:
 *   --config         Scaffold a `devkit.php` override file in the project root
 *   --skip-install   Generate configs only (skip composer install step)
 *   --lock           Pin the installed tool versions in `devkit.lock` (commit it)
 *
 * @internal
 *
 * @since 1.0.0
 */
final class InitCommand extends AbstractCommand
{
    public function __construct(
        private readonly MigrationDetector $detector,
    ) {}

    #[Override]
    public function name(): string
    {
        return 'init';
    }

    #[Override]
    public function description(): string
    {
        return 'Generate .kcode/ and install the toolchain (--config, --lock, --skip-install)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode init [--config] [--lock] [--skip-install]';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $this->banner('KaririCode Devkit — Init');

        $context = $devkit->context();
        $this->info("Project: {$context->projectName}");
        $this->info("Namespace: {$context->namespace}");
        $this->info("PHP: {$context->phpVersion}");

        // ── Phase 1: Generate config files into .kcode/ ─────────────────
        $gitIgnore = $devkit->ignoreToolchainDirectory();
        $count = $devkit->init();

        $this->line();
        $this->info("Generated {$count} config file(s) in .kcode/");
        $this->reportGitIgnore($gitIgnore);

        // ── Phase 2: Install dev tools into .kcode/vendor/ ──────────────
        if (! $this->hasFlag($arguments, '--skip-install')) {
            $this->line();
            $this->info('Installing dev tools into .kcode/vendor/ ...');

            $exitCode = $devkit->installTools($context->projectRoot);

            if (0 !== $exitCode) {
                $this->warning("composer install failed (exit {$exitCode}). Run manually:");
                $this->line("  composer install --working-dir={$context->devkitDir} --no-interaction");

                return $exitCode;
            }

            $this->info('Dev tools installed in .kcode/vendor/bin/');

            if ($this->hasFlag($arguments, '--lock')) {
                if (ToolsPin::Written === $devkit->lockTools()) {
                    $this->info('Pinned tool versions in devkit.lock — commit it for reproducible gates.');
                } else {
                    $this->warning('Could not write devkit.lock: .kcode/composer.lock not found.');
                }
            }
        }

        // ── Phase 3: Scaffold devkit.php if requested ────────────────────
        if ($this->hasFlag($arguments, '--config')) {
            $this->scaffoldDevkitConfig($context->projectRoot);
        }

        // ── Phase 4: Hint about redundant legacy configs ──────────────────
        try {
            $this->hintAtMigration($context);
        } catch (UnreadableProjectFileException $unreadable) {
            // What init was asked for is done; only the hint is missing.
            $this->warning($unreadable->getMessage());
        }

        return 0;
    }

    /** Say which root configs are in use, and what kcode replaces in the project. */
    private function hintAtMigration(ProjectContext $context): void
    {
        // With root_configs enabled, root tool configs are in use, not redundant.
        $migration = $this->detector->detect($context->projectRoot, $context->rootConfigs);

        if ($context->rootConfigs) {
            $inUse = $this->detector->rootToolConfigs($context->projectRoot);

            if ([] !== $inUse) {
                $this->info('Root configs in use (root_configs): ' . implode(', ', $inUse));
            }
        }

        if ($migration->hasRedundancies) {
            $this->line();
            $this->warning(\sprintf(
                'Found %d redundant item(s) that kcode replaces.',
                $migration->totalItems,
            ));
            $this->line("  Run \033[1mkcode migrate\033[0m to review and clean up.");
        }
    }

    /** Say what changed in .gitignore, and nothing when a line already ignored .kcode/. */
    private function reportGitIgnore(GitIgnoreChange $change): void
    {
        $message = match ($change) {
            GitIgnoreChange::Created => 'Created .gitignore, which ignores .kcode/ (regenerate with kcode init)',
            GitIgnoreChange::Appended => '.kcode/ added to .gitignore (regenerate with kcode init)',
            GitIgnoreChange::Migrated => '.kcode/build/ replaced by .kcode/ in .gitignore (regenerate with kcode init)',
            GitIgnoreChange::Unchanged => null,
        };

        if (null !== $message) {
            $this->info($message);
        }
    }

    private function scaffoldDevkitConfig(string $projectRoot): void
    {
        $configPath = $projectRoot . DIRECTORY_SEPARATOR . DevkitConfig::FILE;

        if (is_file($configPath)) {
            $this->warning('devkit.php already exists — skipping scaffold.');

            return;
        }

        $content = <<<'PHP_WRAP'
            <?php

            declare(strict_types=1);

            /**
             * KaririCode Devkit — Project Overrides
             *
             * This file customizes the devkit behavior for this project.
             * Only uncomment the keys you need to change — unset keys use
             * auto-detected values from composer.json + selected profile defaults.
             *
             * Merge semantics:
             *   - cs_fixer_rules → MERGED with selected profile defaults (your rules win on conflict)
             *   - tools          → MERGED with the default tools (your version constraints win)
             *   - rector_sets    → REPLACES selected profile defaults entirely
             *   - All others     → REPLACES the auto-detected value
             *
             * After editing, run: kcode init
             *
             * @see https://github.com/KaririCode-PHP/devkit
             */

            return [
                // ── Adoption and policy ──────────────────────────────────
                // 'quality_profile' => 'generic', // or 'kariricode'; legacy default preserved
                // 'auto_provision'  => true,      // false disables on-demand installation

                // ── Project Identity ──────────────────────────────────────
                // 'project_name'  => 'example/library',
                // 'namespace'     => 'Example\\Library',

                // ── PHP Version ───────────────────────────────────────────
                // 'php_version'   => '8.4',

                // ── Static Analysis ───────────────────────────────────────
                // 'phpstan_level' => 9,       // 0–10, the highest is the strictest (default: 9)
                // 'psalm_level'   => 3,       // 1–8, the lowest is the strictest (default: 3)

                // ── Directories ───────────────────────────────────────────
                // 'source_dirs'   => ['src'],
                // 'test_dirs'     => ['tests'],
                // 'exclude_dirs'  => ['src/Contract'],  // excluded from static analysis

                // ── Test Suites ───────────────────────────────────────────
                // 'test_suites' => [
                //     'Unit'        => 'tests/Unit',
                //     'Integration' => 'tests/Integration',
                // ],

                // ── Coverage ──────────────────────────────────────────────
                // 'coverage_exclude' => ['src/Exception'],

                // ── Code Style (MERGED with selected profile defaults) ──────────
                // 'cs_fixer_rules' => [
                //     'concat_space' => ['spacing' => 'one'],
                //     'yoda_style'   => false,
                // ],

                // ── Rector (REPLACES selected profile defaults) ─────────────────
                // 'rector_sets' => [
                //     'LevelSetList::UP_TO_PHP_84',
                //     'SetList::CODE_QUALITY',
                //     'SetList::DEAD_CODE',
                //     'SetList::TYPE_DECLARATION',
                // ],

                // ── Tools (MERGED: changes a version or adds a package) ───
                // 'tools' => [
                //     'phpunit'      => '^12.5',
                //     'phpstan'      => '^2.0',
                //     'php-cs-fixer' => '^3.64',
                //     'rector'       => '^2.0',
                //     'psalm'        => '^6.0',
                // ],
            ];
            PHP_WRAP;

        ProjectFiles::write($configPath, $content . PHP_EOL);

        $this->line();
        $this->info('Scaffolded devkit.php in project root.');
        $this->line("  Edit it, then run \033[1mkcode init\033[0m to regenerate configs.");
    }
}
