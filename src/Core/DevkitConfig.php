<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const DIRECTORY_SEPARATOR;

use KaririCode\Devkit\Exception\ConfigurationException;

/**
 * Loads and validates `devkit.php` project overrides from the project root.
 *
 * The config file is optional. When absent, all defaults apply.
 * When present, it must return an associative array. Unknown keys
 * are silently ignored (forward-compatible with future versions).
 *
 * The file lives at the project root (not inside `.kcode/`) because
 * `.kcode/` is gitignored. Overrides are user-owned configuration
 * that must survive `git clone`.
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
 *     'phpstan_level'    => 9,                // 0–9
 *     'psalm_level'      => 3,                // 1–9
 *     'source_dirs'      => ['src'],          // relative to project root
 *     'test_dirs'        => ['tests'],
 *     'exclude_dirs'     => ['src/Contract'], // excluded from analysis
 *     'test_suites'      => ['Unit' => 'tests/Unit', 'Integration' => 'tests/Integration'],
 *     'coverage_exclude'  => ['src/Exception'],
 *     'cs_fixer_rules'   => [],               // MERGED with selected profile defaults
 *     'rector_sets'      => [],               // REPLACES selected profile defaults
 *     'tools'            => [                 // version constraints (optional)
 *         'phpunit'       => '^11.0',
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
 * @since 1.0.0
 */
final readonly class DevkitConfig
{
    private const string CONFIG_FILE = 'devkit.php';

    /** @var array<string, mixed> */
    public array $overrides;

    /** Whether `devkit.php` exists in the project root (an explicit opt-in). */
    public bool $exists;

    public function __construct(string $projectRoot)
    {
        $configPath = $projectRoot . DIRECTORY_SEPARATOR . self::CONFIG_FILE;
        $this->exists = is_file($configPath);

        if (! $this->exists) {
            $this->overrides = [];

            return;
        }

        if (! is_readable($configPath)) {
            throw ConfigurationException::fileNotReadable($configPath);
        }

        $loaded = require $configPath;

        if (! \is_array($loaded)) {
            throw ConfigurationException::invalidOverride(
                self::CONFIG_FILE,
                'Must return an array.',
            );
        }

        /** @var array<string, mixed> $loaded */
        $this->overrides = $loaded;
    }

    /** A boolean setting, or the default when devkit.php does not set it. */
    public function bool(string $key, bool $default): bool
    {
        return $this->sets($key) ? Decoded::bool($this->overrides[$key]) ?? throw $this->mismatch($key, 'boolean') : $default;
    }

    /** An integer setting, or the default when devkit.php does not set it. */
    public function int(string $key, int $default): int
    {
        return $this->sets($key) ? Decoded::int($this->overrides[$key]) ?? throw $this->mismatch($key, 'integer') : $default;
    }

    /** A string setting, or the default when devkit.php does not set it. */
    public function string(string $key, string $default): string
    {
        return $this->sets($key) ? Decoded::string($this->overrides[$key]) ?? throw $this->mismatch($key, 'string') : $default;
    }

    /**
     * A list of strings, or the default when devkit.php does not set it.
     *
     * @param list<string>|null $default
     * @return list<string>|null
     */
    public function stringList(string $key, ?array $default): ?array
    {
        return $this->sets($key) ? Decoded::stringList($this->overrides[$key]) ?? throw $this->mismatch($key, 'a list of strings') : $default;
    }

    /**
     * Strings by name, or the default when devkit.php does not set it.
     *
     * @param array<string, string> $default
     * @return array<string, string>
     */
    public function stringMap(string $key, array $default): array
    {
        return $this->sets($key) ? Decoded::stringMap($this->overrides[$key]) ?? throw $this->mismatch($key, 'an array of strings by name') : $default;
    }

    /**
     * Values by name, or the default when devkit.php does not set it.
     *
     * @param array<string, mixed> $default
     * @return array<string, mixed>
     */
    public function map(string $key, array $default): array
    {
        return $this->sets($key) ? Decoded::map($this->overrides[$key]) ?? throw $this->mismatch($key, 'an array by name') : $default;
    }

    /**
     * An array, or the default when devkit.php does not set it; its entries are for the caller to check.
     *
     * @param array<array-key, mixed> $default
     * @return array<array-key, mixed>
     */
    public function array(string $key, array $default): array
    {
        return $this->sets($key) ? Decoded::array($this->overrides[$key]) ?? throw $this->mismatch($key, 'array') : $default;
    }

    private function sets(string $key): bool
    {
        return \array_key_exists($key, $this->overrides);
    }

    private function mismatch(string $key, string $expected): ConfigurationException
    {
        return ConfigurationException::invalidOverride($key, \sprintf('Expected %s, got %s.', $expected, \gettype($this->overrides[$key])));
    }

    /** @return array<string, string> */
    public function toolVersions(): array
    {
        $tools = Decoded::map($this->overrides['tools'] ?? null) ?? [];
        $versions = [];
        foreach (array_keys($tools) as $tool) {
            if (\is_string($tools[$tool])) {
                $versions[$tool] = $tools[$tool];
            }
        }

        return $versions;
    }

    public function hasOverrides(): bool
    {
        return [] !== $this->overrides;
    }
}
