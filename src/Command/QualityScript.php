<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Exception\UnknownQualityScriptException;

/**
 * One quality script bundled with kcode: how its command presents it, and what the script needs to run.
 *
 * @internal
 */
final readonly class QualityScript
{
    /**
     * @param string       $file               The script, under `resources/quality`
     * @param string       $synopsis           The arguments its command takes
     * @param bool         $needsToolchain     Whether it reads what `kcode init` installs
     * @param bool         $reports            Whether it can print the JSON document of a quality tool
     * @param bool         $readsSpecification Whether it gets the manifest of the bundled specification
     * @param bool         $readsLanes         Whether it gets the lanes of the instruction gate
     * @param list<string> $libraries          The other bundled scripts it loads
     */
    private function __construct(
        public string $file,
        public string $description,
        public string $synopsis,
        public bool $needsToolchain = false,
        public bool $reports = false,
        public bool $readsSpecification = false,
        public bool $readsLanes = false,
        public array $libraries = [],
    ) {}

    /** The script of a command. The fixed list keeps the command line from selecting another file. */
    public static function of(string $command): self
    {
        return match ($command) {
            'complexity' => new self(
                file: 'complexity.php',
                description: 'Check architectural complexity budgets [source-dir [baseline.json]]',
                synopsis: '[<source-dir> [<baseline.json>]] [--json]',
                needsToolchain: true,
                reports: true,
                readsSpecification: true,
                readsLanes: true,
                libraries: ['cognitive/CognitiveComplexity.php', 'cognitive/LegacyCognitiveTransport.php'],
            ),
            'secret:scan' => new self(
                file: 'secret-scan.php',
                description: 'Scan project files for credential patterns [--self-test]',
                synopsis: '[--self-test]',
            ),
            'sbom' => new self(
                file: 'sbom.php',
                description: 'Generate CycloneDX 1.5 from Composer locks [output]',
                synopsis: '[<output>]',
            ),
            'config:providers' => new self(
                file: 'config-providers.php',
                description: 'Check that the configuration each ConfigProvider declares agrees with itself [source-dir]',
                synopsis: '[<source-dir>] [--json]',
                reports: true,
            ),
            'coverage:evidence' => new self(
                file: 'coverage-evidence.php',
                description: 'Export trusted PHPUnit line-coverage evidence',
                synopsis: '<coverage.php> <repository> <revision> <run_id> <output.json>',
                needsToolchain: true,
            ),
            default => throw UnknownQualityScriptException::commandNotBundled(),
        };
    }
}
