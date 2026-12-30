<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const DIRECTORY_SEPARATOR;
use const JSON_THROW_ON_ERROR;

use JsonException;
use KaririCode\Devkit\Exception\InvalidDevkitConfigurationException;
use KaririCode\Devkit\Exception\InvalidProjectManifestException;
use KaririCode\Devkit\Exception\ProjectManifestNotFoundException;

/**
 * Finds out what kcode needs to know about a project, from its composer.json, its directories and its devkit.php.
 *
 * composer.json gives the name, the namespace, the PHP version and the PSR-4 directories, and the usual layout of the
 * test directories gives the suites. A setting of devkit.php takes the place of what was detected, and its
 * `cs_fixer_rules` are merged with the rules of the quality profile.
 *
 * @internal
 *
 * @since 1.0.0
 */
final class ProjectDetector
{
    /** The PHP version of a project whose composer.json names none. */
    private const string DEFAULT_PHP = '8.4';

    private const int DEFAULT_PHPSTAN_LEVEL = 9;

    private const int DEFAULT_PSALM_LEVEL = 3;

    public function detect(string $workingDirectory): ProjectContext
    {
        $composer = $this->manifest($workingDirectory);

        // Load overrides from project root devkit.php (not from .kcode/)
        $config = new DevkitConfig($workingDirectory);

        $sourceDirs = $config->stringList('source_dirs', null)
            ?? $this->detectPsr4Dirs($workingDirectory, $this->psr4($composer, 'autoload'), ['src']);

        $testDirs = $config->stringList('test_dirs', null)
            ?? $this->detectPsr4Dirs($workingDirectory, $this->psr4($composer, 'autoload-dev'), ['tests']);

        $projectName = $this->projectName($composer, $workingDirectory);
        $phpVersion = $config->string('php_version', $this->detectPhpVersion($composer));

        // Legacy prefix detection is only a compatibility bridge.
        $legacyComponent = str_starts_with(strtolower($projectName), ComponentRepository::VENDOR . '/');
        $profile = $this->qualityProfile($config, $legacyComponent);
        $legacyProfile = QualityProfile::KaririCode === $profile;
        $autoProvision = $this->autoProvision($config, $workingDirectory, $legacyComponent);

        return new ProjectContext(
            projectRoot: $workingDirectory,
            projectName: $config->string('project_name', $projectName),
            namespace: $config->string('namespace', $this->detectNamespace($composer)),
            phpVersion: $phpVersion,
            phpstanLevel: $config->int('phpstan_level', self::DEFAULT_PHPSTAN_LEVEL),
            psalmLevel: $config->int('psalm_level', self::DEFAULT_PSALM_LEVEL),
            sourceDirs: $sourceDirs,
            testDirs: $testDirs,
            excludeDirs: $config->stringList('exclude_dirs', $legacyProfile ? ['src/Contract'] : []) ?? [],
            testSuites: $config->stringMap('test_suites', $this->detectTestSuites($workingDirectory, $testDirs)),
            coverageExclude: $config->stringList('coverage_exclude', []) ?? [],
            csFixerRules: array_merge($legacyProfile ? self::DEFAULT_CS_RULES : ['@PSR12' => true], $config->map('cs_fixer_rules', [])),
            rectorSets: $config->stringList('rector_sets', $legacyProfile ? self::DEFAULT_RECTOR_SETS : ['SetList::CODE_QUALITY']) ?? [],
            toolVersions: $config->toolVersions(),
            kaririCodeComponent: $config->exists || $legacyComponent,
            docker: DockerConfiguration::settings($config->array('docker', []), $phpVersion),
            rootConfigs: $config->bool('root_configs', false),
            autoProvision: $autoProvision,
            qualityProfile: $profile,
            assurance: $config->array('assurance', []),
            performance: $config->array('performance', []),
            manifest: $composer,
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
            throw ProjectManifestNotFoundException::atPath($workingDirectory);
        }

        $raw = @file_get_contents($composerPath);

        if (false === $raw) {
            throw ProjectManifestNotFoundException::atPath($workingDirectory);
        }

        try {
            return Decoded::map(json_decode($raw, true, flags: JSON_THROW_ON_ERROR)) ?? throw InvalidProjectManifestException::atPath($workingDirectory);
        } catch (JsonException $failure) {
            throw InvalidProjectManifestException::atPath($workingDirectory, $failure);
        }
    }

    /**
     * The PSR-4 map of one autoload section of composer.json, "autoload" or "autoload-dev".
     *
     * @param array<string, mixed> $composer
     *
     * @return array<string, list<string>> The directories of each namespace prefix; an entry of another form is left out
     */
    private function psr4(array $composer, string $section): array
    {
        $psr4 = Decoded::map(Decoded::array($composer[$section] ?? null)['psr-4'] ?? null) ?? [];

        return array_filter(array_map(
            static fn(mixed $paths): array => \is_string($paths) ? [$paths] : Decoded::stringList($paths) ?? [],
            $psr4,
        ));
    }

    /** @param array<string, mixed> $composer */
    private function projectName(array $composer, string $workingDirectory): string
    {
        return isset($composer['name']) && \is_string($composer['name'])
            ? $composer['name']
            : basename($workingDirectory);
    }

    private function qualityProfile(DevkitConfig $config, bool $legacyComponent): QualityProfile
    {
        $default = $legacyComponent ? QualityProfile::KaririCode : QualityProfile::Generic;

        return QualityProfile::tryFrom($config->string('quality_profile', $default->value)) ?? throw InvalidDevkitConfigurationException::expectedQualityProfile();
    }

    /**
     * Whether the toolchain is installed on demand. By default it is for a project that adopted Devkit
     * (a devkit.php, a toolchain lock or a .kcode/ directory) and for a legacy component.
     */
    private function autoProvision(DevkitConfig $config, string $workingDirectory, bool $legacyComponent): bool
    {
        return $config->bool(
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
            return rtrim($ns, '\\');
        }

        return 'App';
    }

    /** @param array<string, mixed> $composer */
    private function detectPhpVersion(array $composer): string
    {
        $constraint = Decoded::string(Decoded::array($composer['require'] ?? null)['php'] ?? null) ?? self::DEFAULT_PHP;

        return preg_match('/(\d+\.\d+)/', $constraint, $m) ? $m[1] : self::DEFAULT_PHP;
    }

    /**
     * @param array<string, list<string>> $psr4Map
     * @param list<string> $fallbackDirs Context-aware fallback directories.
     * @return list<string> Absolute paths
     */
    private function detectPsr4Dirs(string $root, array $psr4Map, array $fallbackDirs): array
    {
        $dirs = [];

        foreach ($psr4Map as $paths) {
            foreach ($paths as $path) {
                $absolute = $root . DIRECTORY_SEPARATOR . rtrim($path, '/');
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
