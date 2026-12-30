<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const DIRECTORY_SEPARATOR;

use KaririCode\Devkit\Exception\InvalidDevkitConfigurationException;
use KaririCode\Devkit\ValueObject\ConfigurationValueShape;

/**
 * Reads the settings that a project keeps in its `devkit.php`, and refuses one of the wrong type.
 *
 * The file is optional: without it, every setting has its default. It must return an array. A key that kcode does not
 * know is ignored, so a file written for a later version still works.
 *
 * The file lives at the root of the project and not inside `.kcode/`, which is not committed: the settings belong to
 * the project and must survive `git clone`.
 *
 * ## Supported Keys
 *
 * ```php
 * <?php return [
 *     'quality_profile'  => 'generic',          // generic or kariricode
 *     'auto_provision'   => true,               // explicit adoption or opt-out
 *     'project_name'     => 'example/library',
 *     'namespace'        => 'KaririCode\\Parser',
 *     'php_version'      => '8.4',
 *     'phpstan_level'    => 9,                // 0 to 10 in PHPStan 2; the highest is the strictest
 *     'psalm_level'      => 3,                // 1 to 8; the lowest is the strictest
 *     'source_dirs'      => ['src'],          // relative to project root
 *     'test_dirs'        => ['tests'],
 *     'exclude_dirs'     => ['src/Contract'], // excluded from analysis
 *     'test_suites'      => ['Unit' => 'tests/Unit', 'Integration' => 'tests/Integration'],
 *     'coverage_exclude'  => ['src/Exception'],
 *     'cs_fixer_rules'   => [],               // MERGED with selected profile defaults
 *     'rector_sets'      => [],               // REPLACES selected profile defaults
 *     'tools'            => [                 // version constraints (optional)
 *         'phpunit'       => '^12.5',
 *         'phpstan'       => '^2.0',
 *         'php-cs-fixer'  => '^3.64',
 *         'rector'        => '^2.0',
 *         'psalm'         => '^6.0',
 *         'mockery/mockery' => '^1.6',        // any Composer package joins the toolchain
 *     ],
 *     'root_configs'     => false,            // true: committed root tool configs win (since 1.2.1)
 *     'assurance'        => [                 // kcode assure: default profile and changes per profile
 *         'profile'      => 'standard',       // fast or standard
 *         'profiles'     => ['fast' => ['tests' => ['arguments' => ['--suite=Unit']]]],
 *     ],
 *     'performance'      => [                 // kcode perf:audit and kcode perf:cachegrind (ADR-027)
 *         'disabled_rules'       => [],                        // KC-PERF rule IDs left out
 *         'audit_baseline'       => 'perf-audit-baseline.json', // accepted findings with reasons
 *         'benchmarks'           => ['parse' => ['script' => 'benchmarks/parse.php']],
 *         'modes'                => ['opcache', 'jit'],         // plain, opcache, jit
 *         'tolerance'            => 0.01,
 *         'instruction_baseline' => 'performance-baseline.json',
 *     ],
 *     'docker'           => [                 // container runtime (kcode up / --docker)
 *         'enabled'      => false,
 *         'php_version'  => '8.4',
 *         'image'        => null,
 *         'extensions'   => ['pcov', 'xdebug', 'intl', 'zip'],
 *         'packages'     => [],
 *         'ini'          => [],
 *         'environment'  => [],
 *         'ports'        => [],
 *         'services'     => [],
 *         'service'      => [],
 *     ],
 * ];
 * ```
 *
 * @internal
 *
 * @since 1.0.0
 */
final readonly class DevkitConfig
{
    /** The file at the root of a project that holds its settings. */
    public const string FILE = 'devkit.php';

    /** @var array<array-key, mixed> */
    public array $overrides;

    /** Whether `devkit.php` exists in the project root (an explicit opt-in). */
    public bool $exists;

    public function __construct(string $projectRoot)
    {
        $configPath = $projectRoot . DIRECTORY_SEPARATOR . self::FILE;
        $this->exists = is_file($configPath);

        if (! $this->exists) {
            $this->overrides = [];

            return;
        }

        if (! is_readable($configPath)) {
            throw InvalidDevkitConfigurationException::fileNotReadable($configPath);
        }

        $loaded = Decoded::array(require $configPath);

        if (null === $loaded) {
            throw InvalidDevkitConfigurationException::configurationMustReturnArray();
        }

        $this->overrides = $loaded;
    }

    /** A boolean setting, or the default when devkit.php does not set it. */
    public function bool(string $key, bool $default): bool
    {
        return $this->sets($key) ? Decoded::bool($this->overrides[$key]) ?? throw InvalidDevkitConfigurationException::typeMismatch(key: $key, expected: ConfigurationValueShape::Boolean, actual: $this->overrides[$key]) : $default;
    }

    /** An integer setting, or the default when devkit.php does not set it. */
    public function int(string $key, int $default): int
    {
        return $this->sets($key) ? Decoded::int($this->overrides[$key]) ?? throw InvalidDevkitConfigurationException::typeMismatch(key: $key, expected: ConfigurationValueShape::Integer, actual: $this->overrides[$key]) : $default;
    }

    /** A string setting, or the default when devkit.php does not set it. */
    public function string(string $key, string $default): string
    {
        return $this->sets($key) ? Decoded::string($this->overrides[$key]) ?? throw InvalidDevkitConfigurationException::typeMismatch(key: $key, expected: ConfigurationValueShape::String, actual: $this->overrides[$key]) : $default;
    }

    /**
     * A list of strings, or the default when devkit.php does not set it.
     *
     * @param list<string>|null $default
     * @return list<string>|null
     */
    public function stringList(string $key, ?array $default): ?array
    {
        return $this->sets($key) ? Decoded::stringList($this->overrides[$key]) ?? throw InvalidDevkitConfigurationException::typeMismatch(key: $key, expected: ConfigurationValueShape::StringList, actual: $this->overrides[$key]) : $default;
    }

    /**
     * Strings by name, or the default when devkit.php does not set it.
     *
     * @param array<string, string> $default
     * @return array<string, string>
     */
    public function stringMap(string $key, array $default): array
    {
        return $this->sets($key) ? Decoded::stringMap($this->overrides[$key]) ?? throw InvalidDevkitConfigurationException::typeMismatch(key: $key, expected: ConfigurationValueShape::StringsByName, actual: $this->overrides[$key]) : $default;
    }

    /**
     * Values by name, or the default when devkit.php does not set it.
     *
     * @param array<string, mixed> $default
     * @return array<string, mixed>
     */
    public function map(string $key, array $default): array
    {
        return $this->sets($key) ? Decoded::map($this->overrides[$key]) ?? throw InvalidDevkitConfigurationException::typeMismatch(key: $key, expected: ConfigurationValueShape::ValuesByName, actual: $this->overrides[$key]) : $default;
    }

    /**
     * An array, or the default when devkit.php does not set it; its entries are for the caller to check.
     *
     * @param array<array-key, mixed> $default
     * @return array<array-key, mixed>
     */
    public function array(string $key, array $default): array
    {
        return $this->sets($key) ? Decoded::array($this->overrides[$key]) ?? throw InvalidDevkitConfigurationException::typeMismatch(key: $key, expected: ConfigurationValueShape::Array, actual: $this->overrides[$key]) : $default;
    }

    private function sets(string $key): bool
    {
        return \array_key_exists($key, $this->overrides);
    }

    /**
     * The version constraint of each entry of `tools`, by the name the project gave it.
     *
     * @return array<string, string>
     */
    public function toolVersions(): array
    {
        if (! $this->sets('tools')) {
            return [];
        }
        $entries = Decoded::array($this->overrides['tools']) ?? throw InvalidDevkitConfigurationException::typeMismatch(
            key: 'tools',
            expected: ConfigurationValueShape::StringsByName,
            actual: $this->overrides['tools'],
        );
        $versions = [];
        foreach (array_keys($entries) as $name) {
            $key = \sprintf('tools[%s]', $name);
            if (! \is_string($name)) {
                throw InvalidDevkitConfigurationException::typeMismatch(key: $key, expected: ConfigurationValueShape::String, actual: $name);
            }
            $versions[$name] = Decoded::string($entries[$name]) ?? throw InvalidDevkitConfigurationException::typeMismatch(
                key: $key,
                expected: ConfigurationValueShape::String,
                actual: $entries[$name],
            );
        }

        return $versions;
    }

    public function hasOverrides(): bool
    {
        return [] !== $this->overrides;
    }
}
