<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

/**
 * Lists what Devkit replaces in a project: the packages, configurations, caches, Docker files and Composer scripts that
 * `kcode migrate` removes, moves or rewrites.
 *
 * It changes nothing itself: {@see \KaririCode\Devkit\Core\MigrationService} applies it.
 *
 * @internal
 *
 * @since 1.0.0
 */
final readonly class MigrationReport
{
    public bool $hasRedundancies;
    public int $totalItems;

    /**
     * @param array<string, string>        $redundantPackages    Removed from require-dev: package → constraint
     * @param list<string>                 $redundantConfigFiles Filenames relative to project root
     * @param list<string>                 $redundantCachePaths  Cache paths relative to project root
     * @param list<string>                 $legacyDockerPaths    Per-component Docker scaffolding (since 1.2.0)
     * @param array<string, string>        $relocatedPackages    Moved to devkit.php → tools: package → constraint (since 1.2.0)
     * @param array<string, ScriptRewrite> $scriptRewrites       Composer scripts rewritten to kcode, by name (since 1.2.0)
     */
    public function __construct(
        public string $projectRoot,
        public array $redundantPackages,
        public array $redundantConfigFiles,
        public array $redundantCachePaths,
        public array $legacyDockerPaths = [],
        public array $relocatedPackages = [],
        public array $scriptRewrites = [],
    ) {
        $this->totalItems = \count($redundantPackages)
            + \count($redundantConfigFiles)
            + \count($redundantCachePaths)
            + \count($legacyDockerPaths)
            + \count($relocatedPackages)
            + \count($scriptRewrites);
        $this->hasRedundancies = $this->totalItems > 0;
    }

    public function hasPackages(): bool
    {
        return [] !== $this->redundantPackages;
    }

    public function hasConfigFiles(): bool
    {
        return [] !== $this->redundantConfigFiles;
    }

    public function hasCachePaths(): bool
    {
        return [] !== $this->redundantCachePaths;
    }

    /** @since 1.2.0 */
    public function hasDockerPaths(): bool
    {
        return [] !== $this->legacyDockerPaths;
    }

    /** @since 1.2.0 */
    public function hasRelocatedPackages(): bool
    {
        return [] !== $this->relocatedPackages;
    }

    /** @since 1.2.0 */
    public function hasScriptRewrites(): bool
    {
        return [] !== $this->scriptRewrites;
    }

    /**
     * Whether composer.json changes (packages or scripts).
     *
     * @since 1.2.0
     */
    public function changesComposerManifest(): bool
    {
        return $this->hasPackages() || $this->hasRelocatedPackages() || $this->hasScriptRewrites();
    }
}
