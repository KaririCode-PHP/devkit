<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const DIRECTORY_SEPARATOR;
use const JSON_THROW_ON_ERROR;

use JsonException;
use KaririCode\Devkit\Exception\ConfigurationException;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\ValueObject\DockerSettings;

/**
 * Builds a ProjectContext by scanning filesystem and merging overrides.
 *
 * Detection strategy:
 *   1. Parse composer.json for namespace, name, PHP version, PSR-4 paths
 *   2. Detect test suite directories from standard layout
 *   3. Load `devkit.php` overrides from project root via DevkitConfig
 *   4. Merge overrides onto detected defaults
 *
 * @since 1.0.0
 */
final class ProjectDetector
{
    public function detect(string $workingDirectory): ProjectContext
    {
        $composer = $this->manifest($workingDirectory);

        // Load overrides from project root devkit.php (not from .kcode/)
        $config = new DevkitConfig($workingDirectory);

        $sourceDirs = $config->get('source_dirs', null)
            ?? $this->detectPsr4Dirs($workingDirectory, $this->psr4($composer, 'autoload'), ['src']);

        $testDirs = $config->get('test_dirs', null)
            ?? $this->detectPsr4Dirs($workingDirectory, $this->psr4($composer, 'autoload-dev'), ['tests']);

        $projectName = $this->projectName($composer, $workingDirectory);
        $phpVersion = $config->get('php_version', $this->detectPhpVersion($composer));

        // Legacy prefix detection is only a compatibility bridge.
        $legacyComponent = str_starts_with(strtolower($projectName), self::LEGACY_VENDOR);
        $profile = $this->qualityProfile($config, $legacyComponent);
        $legacyProfile = 'kariricode' === $profile;
        $autoProvision = $this->autoProvision($config, $workingDirectory, $legacyComponent);

        return new ProjectContext(
            projectRoot: $workingDirectory,
            projectName: $config->get('project_name', $projectName),
            namespace: $config->get('namespace', $this->detectNamespace($composer)),
            phpVersion: $phpVersion,
            phpstanLevel: $config->get('phpstan_level', 9),
            psalmLevel: $config->get('psalm_level', 3),
            sourceDirs: $sourceDirs,
            testDirs: $testDirs,
            excludeDirs: $config->get('exclude_dirs', $legacyProfile ? ['src/Contract'] : []),
            testSuites: $config->get('test_suites', $this->detectTestSuites($workingDirectory, $testDirs)),
            coverageExclude: $config->get('coverage_exclude', []),
            csFixerRules: array_merge($legacyProfile ? self::DEFAULT_CS_RULES : ['@PSR12' => true], $config->get('cs_fixer_rules', [])),
            rectorSets: $config->get('rector_sets', $legacyProfile ? self::DEFAULT_RECTOR_SETS : ['SetList::CODE_QUALITY']),
            toolVersions: $config->toolVersions(),
            kaririCodeComponent: $config->exists || $legacyComponent,
            docker: DockerSettings::fromArray($config->get('docker', []), $phpVersion),
            rootConfigs: $config->get('root_configs', false),
            autoProvision: $autoProvision,
            qualityProfile: $profile,
            assurance: $config->get('assurance', []),
        );
    }

    // ── Detection helpers ─────────────────────────────────────────

    /**
     * The decoded composer.json of the project.
     *
     * @return array<string, mixed>
     */
    private function manifest(string $workingDirectory): array
    {
        $composerPath = $workingDirectory . DIRECTORY_SEPARATOR . 'composer.json';

        if (! is_file($composerPath)) {
            throw DevkitException::projectNotDetected($workingDirectory);
        }

        $raw = file_get_contents($composerPath);

        if (false === $raw) {
            throw DevkitException::projectNotDetected($workingDirectory);
        }

        try {
            $composer = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw DevkitException::invalidManifest($workingDirectory);
        }
        if (! \is_array($composer)) {
            throw DevkitException::invalidManifest($workingDirectory);
        }
        /** @var array<string, mixed> $composer */

        return $composer;
    }

    /**
     * The PSR-4 map of one autoload section of composer.json, "autoload" or "autoload-dev".
     *
     * @param array<string, mixed> $composer
     *
     * @return array<string, string|list<string>>
     */
    private function psr4(array $composer, string $section): array
    {
        $autoload = \is_array($composer[$section] ?? null) ? $composer[$section] : [];

        /** @var array<string, string|list<string>> $psr4 */
        $psr4 = \is_array($autoload['psr-4'] ?? null) ? $autoload['psr-4'] : [];

        return $psr4;
    }

    /** @param array<string, mixed> $composer */
    private function projectName(array $composer, string $workingDirectory): string
    {
        return isset($composer['name']) && \is_string($composer['name'])
            ? $composer['name']
            : basename($workingDirectory);
    }

    private function qualityProfile(DevkitConfig $config, bool $legacyComponent): string
    {
        $profile = $config->get('quality_profile', $legacyComponent ? 'kariricode' : 'generic');

        if (! \in_array($profile, ['generic', 'kariricode'], true)) {
            throw ConfigurationException::invalidOverride('quality_profile', 'Expected generic or kariricode.');
        }

        return $profile;
    }

    /**
     * Whether the toolchain is installed on demand. By default it is for a project that adopted Devkit
     * (a devkit.php, a toolchain lock or a .kcode/ directory) and for a legacy component.
     */
    private function autoProvision(DevkitConfig $config, string $workingDirectory, bool $legacyComponent): bool
    {
        return $config->get(
            'auto_provision',
            $config->exists
                || is_file($workingDirectory . DIRECTORY_SEPARATOR . ToolchainState::LOCK_FILE)
                || is_dir($workingDirectory . DIRECTORY_SEPARATOR . '.kcode')
                || $legacyComponent,
        );
    }

    /** @param array<string, mixed> $composer */
    private function detectNamespace(array $composer): string
    {
        foreach ($this->psr4($composer, 'autoload') as $ns => $path) {
            return rtrim((string) $ns, '\\');
        }

        return 'App';
    }

    /** @param array<string, mixed> $composer */
    private function detectPhpVersion(array $composer): string
    {
        $require = \is_array($composer['require'] ?? null) ? $composer['require'] : [];
        $constraint = \is_string($require['php'] ?? null) ? $require['php'] : '^8.4';

        return preg_match('/(\d+\.\d+)/', $constraint, $m) ? $m[1] : '8.4';
    }

    /**
     * @param array<string, string|list<string>> $psr4Map
     * @param list<string> $fallbackDirs Context-aware fallback directories.
     * @return list<string> Absolute paths
     */
    private function detectPsr4Dirs(string $root, array $psr4Map, array $fallbackDirs): array
    {
        $dirs = [];

        foreach ($psr4Map as $paths) {
            foreach ((array) $paths as $path) {
                $absolute = $root . DIRECTORY_SEPARATOR . rtrim((string) $path, '/');
                if (is_dir($absolute)) {
                    $dirs[] = $absolute;
                }
            }
        }

        // Fallback: use context-aware defaults (source → 'src', test → 'tests')
        if ([] === $dirs) {
            foreach ($fallbackDirs as $fallback) {
                $candidate = $root . DIRECTORY_SEPARATOR . $fallback;
                if (is_dir($candidate)) {
                    $dirs[] = $candidate;

                    break;
                }
            }
        }

        return $dirs;
    }

    /**
     * @param list<string> $testDirs
     * @return array<string, string> Suite name → relative path
     */
    private function detectTestSuites(string $root, array $testDirs): array
    {
        $suites = [];
        $standard = ['Unit', 'Integration', 'Conformance', 'Functional'];

        foreach ($testDirs as $testDir) {
            foreach ($standard as $suite) {
                $candidate = $testDir . DIRECTORY_SEPARATOR . $suite;
                if (is_dir($candidate)) {
                    $relative = str_replace($root . DIRECTORY_SEPARATOR, '', $candidate);
                    $suites[$suite] = $relative;
                }
            }
        }

        // If nothing detected, register full test dir
        if ([] === $suites && [] !== $testDirs) {
            $relative = str_replace($root . DIRECTORY_SEPARATOR, '', $testDirs[0]);
            $suites['Default'] = $relative;
        }

        return $suites;
    }

    // ── KaririCode Defaults ───────────────────────────────────────

    private const string LEGACY_VENDOR = 'kariricode/';

    private const array DEFAULT_CS_RULES = [
        '@PSR12' => true,
        '@PHP84Migration' => true,
        'array_syntax' => ['syntax' => 'short'],
        'ordered_imports' => ['sort_algorithm' => 'alpha'],
        'no_unused_imports' => true,
        'trailing_comma_in_multiline' => ['elements' => ['arrays', 'arguments', 'parameters']],
        'phpdoc_scalar' => true,
        'unary_operator_spaces' => true,
        'binary_operator_spaces' => true,
        'blank_line_before_statement' => [
            'statements' => ['break', 'continue', 'declare', 'return', 'throw', 'try'],
        ],
        'class_attributes_separation' => [
            'elements' => ['method' => 'one', 'property' => 'none'],
        ],
        'method_argument_space' => [
            'on_multiline' => 'ensure_fully_multiline',
            'keep_multiple_spaces_after_comma' => true,
        ],
        'single_trait_insert_per_statement' => true,
        'declare_strict_types' => true,
        'native_function_invocation' => [
            'include' => ['@compiler_optimized'],
            'scope' => 'namespaced',
        ],
        'not_operator_with_successor_space' => true,
    ];

    private const array DEFAULT_RECTOR_SETS = [
        'LevelSetList::UP_TO_PHP_84',
        'SetList::CODE_QUALITY',
        'SetList::DEAD_CODE',
        'SetList::TYPE_DECLARATION',
    ];
}
