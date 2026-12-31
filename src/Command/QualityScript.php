<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

/**
 * Describes a quality script that kcode bundles: how its command presents it, and what the script needs to run.
 *
 * @internal
 */
final readonly class QualityScript
{
    /**
     * @param string       $command            The kcode command that runs it
     * @param string       $file               The script, under `resources/quality`
     * @param string       $synopsis           The arguments its command takes
     * @param bool         $needsToolchain     Whether it reads what `kcode init` installs
     * @param bool         $reports            Whether it can print the JSON document of a quality tool
     * @param bool         $readsSpecification Whether it gets the manifest of the bundled specification
     * @param bool         $readsLanes         Whether it gets the lanes of the instruction gate
     * @param list<string> $libraries          The other bundled scripts it loads
     */
    private function __construct(
        public string $command,
        public string $file,
        public string $description,
        public string $synopsis,
        public bool $needsToolchain = false,
        public bool $reports = false,
        public bool $readsSpecification = false,
        public bool $readsLanes = false,
        public array $libraries = [],
    ) {}

    /** @return list<self> Every bundled script, in the order `kcode --help` lists their commands */
    public static function all(): array
    {
        return [self::complexity(), self::secretScan(), self::sbom(), self::configProviders(), self::coverageEvidence()];
    }

    public static function complexity(): self
    {
        return new self(
            command: 'complexity',
            file: 'complexity.php',
            description: 'Check architectural complexity budgets [source-dir [baseline.json]]',
            synopsis: '[<source-dir> [<baseline.json>]] [--json]',
            needsToolchain: true,
            reports: true,
            readsSpecification: true,
            readsLanes: true,
            libraries: ['cognitive/CognitiveComplexity.php', 'cognitive/LegacyCognitiveTransport.php'],
        );
    }

    public static function secretScan(): self
    {
        return new self(
            command: 'secret:scan',
            file: 'secret-scan.php',
            description: 'Scan project files for credential patterns [--self-test]',
            synopsis: '[--self-test] [--json]',
            reports: true,
        );
    }

    public static function sbom(): self
    {
        return new self(
            command: 'sbom',
            file: 'sbom.php',
            description: 'Generate CycloneDX 1.5 from Composer locks [output]',
            synopsis: '[<output>]',
        );
    }

    public static function configProviders(): self
    {
        return new self(
            command: 'config:providers',
            file: 'config-providers.php',
            description: 'Check that the configuration each ConfigProvider declares agrees with itself [source-dir]',
            synopsis: '[<source-dir>] [--json]',
            reports: true,
        );
    }

    public static function coverageEvidence(): self
    {
        return new self(
            command: 'coverage:evidence',
            file: 'coverage-evidence.php',
            description: 'Export trusted PHPUnit line-coverage evidence',
            synopsis: '<coverage.php> <repository> <revision> <run_id> <output.json>',
            needsToolchain: true,
        );
    }
}
