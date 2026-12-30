<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const DIRECTORY_SEPARATOR;

use KaririCode\Devkit\ValueObject\DockerSettings;

/**
 * Tells the generators, the runners and the commands about the project they work on: where its files are and what its
 * devkit.php sets.
 *
 * ProjectDetector builds it once. The root and `.kcode/` are absolute paths, and so are the source and test directories
 * that were detected; a path that devkit.php sets stays as it is written there.
 *
 * @internal
 *
 * @since 1.0.0
 */
final readonly class ProjectContext
{
    public string $devkitDir;
    public string $buildDir;

    /**
     * @param list<string>          $sourceDirs          Absolute when detected; as written when devkit.php sets them
     * @param list<string>          $testDirs            Likewise
     * @param list<string>          $excludeDirs         Relative to project root
     * @param array<string, string> $testSuites          Suite name → relative dir
     * @param list<string>          $coverageExclude     Relative to project root
     * @param array<string, mixed>  $csFixerRules        Merged with selected profile defaults
     * @param list<string>          $rectorSets
     * @param array<string, string> $toolVersions        Tool name → version constraint
     * @param bool                  $kaririCodeComponent Legacy compatibility flag; prefer autoProvision
     * @param DockerSettings        $docker              Container runtime settings (`kcode up`, `--docker`)
     * @param bool                  $rootConfigs         Use committed root tool configs instead of the generated ones (since 1.2.1)
     * @param ?bool                 $autoProvision      Resolved adoption policy; null preserves legacy callers
     * @param array<array-key, mixed> $assurance        The `assurance` entry of devkit.php, as written; AssuranceSettingsReader validates it
     * @param array<array-key, mixed> $performance      The `performance` entry of devkit.php, as written; PerformanceSettings and BenchmarkPlanReader validate it
     * @param array<array-key, mixed> $manifest         The composer.json of the project, decoded
     */
    public function __construct(
        public string $projectRoot,
        public string $projectName,
        public string $namespace,
        public string $phpVersion,
        public int $phpstanLevel,
        public int $psalmLevel,
        public array $sourceDirs,
        public array $testDirs,
        public array $excludeDirs,
        public array $testSuites,
        public array $coverageExclude,
        public array $csFixerRules,
        public array $rectorSets,
        public array $toolVersions,
        public bool $kaririCodeComponent = false,
        public DockerSettings $docker = new DockerSettings(),
        public bool $rootConfigs = false,
        public ?bool $autoProvision = null,
        public QualityProfile $qualityProfile = QualityProfile::KaririCode,
        public array $assurance = [],
        public array $performance = [],
        public array $manifest = [],
    ) {
        $this->devkitDir = $projectRoot . DIRECTORY_SEPARATOR . '.kcode';
        $this->buildDir = $this->devkitDir . DIRECTORY_SEPARATOR . 'build';
    }

    /** Absolute path to a file inside `.kcode/`. */
    public function configPath(string $filename): string
    {
        return $this->devkitDir . DIRECTORY_SEPARATOR . $filename;
    }

    /** Absolute path to a file in the project root. */
    public function rootPath(string $filename): string
    {
        return $this->projectRoot . DIRECTORY_SEPARATOR . $filename;
    }

    /** Absolute path inside `.kcode/build/`. */
    public function buildPath(string $filename = ''): string
    {
        return $this->buildDir . ('' !== $filename ? DIRECTORY_SEPARATOR . $filename : '');
    }

    /** @return list<string> Convert absolute source dirs to project-relative paths. */
    public function relativeSourceDirs(): array
    {
        return array_map($this->relativize(...), $this->sourceDirs);
    }

    /** @return list<string> Convert absolute test dirs to project-relative paths. */
    public function relativeTestDirs(): array
    {
        return array_map($this->relativize(...), $this->testDirs);
    }

    public function relativize(string $absolutePath): string
    {
        $prefix = $this->projectRoot . DIRECTORY_SEPARATOR;

        return str_starts_with($absolutePath, $prefix)
            ? substr($absolutePath, \strlen($prefix))
            : $absolutePath;
    }
}
