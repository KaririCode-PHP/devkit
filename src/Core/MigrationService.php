<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const DIRECTORY_SEPARATOR;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

use KaririCode\Devkit\ValueObject\ManifestChanges;
use KaririCode\Devkit\ValueObject\MigrationReport;
use KaririCode\Devkit\ValueObject\ScriptRewrite;

use const PHP_EOL;

use stdClass;

/**
 * Executes the I/O side-effects of a migration: removes files,
 * cache paths, Docker scaffolding, redundant packages and rewrites
 * Composer scripts.
 *
 * Extracted from MigrationReport to preserve the Value Object's
 * immutability (ARFA 1.3 S7) and enforce Single Responsibility (S1).
 *
 * composer.json is decoded into objects, so empty objects such as
 * `"require-dev": {}` or `"extra": {}` survive the rewrite.
 *
 * @internal
 *
 * @since 1.0.0
 */
final readonly class MigrationService
{
    /** What json_encode() indents each level with. */
    private const string JSON_INDENT = '    ';

    public function __construct(
        private DevkitConfigWriter $configWriter = new DevkitConfigWriter(),
    ) {}

    /** Remove config files and cache paths. */
    public function removeFiles(MigrationReport $report): int
    {
        return $this->removePaths($report->projectRoot, [...$report->redundantConfigFiles, ...$report->redundantCachePaths]);
    }

    /**
     * Remove the per-component Docker scaffolding (`.docker/`, compose files,
     * legacy `.env.example` and Makefile).
     *
     * @since 1.2.0
     */
    public function removeDockerScaffolding(MigrationReport $report): int
    {
        return $this->removePaths($report->projectRoot, $report->legacyDockerPaths);
    }

    /**
     * Opt the project into its root tool configs (devkit.php → root_configs).
     *
     * @since 1.2.1
     */
    public function enableRootConfigs(MigrationReport $report): bool
    {
        return $this->configWriter->enableRootConfigs($report->projectRoot);
    }

    /**
     * Remove redundant packages from composer.json require-dev.
     *
     * @return list<string> Package names actually removed.
     */
    public function removePackagesFromComposer(MigrationReport $report): array
    {
        return $this->rewriteComposer($report, array_keys($report->redundantPackages), [])->packages;
    }

    /**
     * Apply every composer.json change of the report in a single write:
     * drop redundant packages, drop relocated packages (only when devkit.php
     * now lists them) and rewrite scripts.
     *
     * @since 1.2.0
     */
    public function updateComposerManifest(MigrationReport $report): ManifestChanges
    {
        $relocated = $this->configWriter->addTools($report->projectRoot, $report->relocatedPackages);

        $packages = array_keys($report->redundantPackages);

        if ($relocated) {
            $packages = [...$packages, ...array_keys($report->relocatedPackages)];
        }

        return $this->rewriteComposer($report, $packages, $report->scriptRewrites, $relocated);
    }

    /**
     * @param list<string>                 $packages Packages to drop from require-dev
     * @param array<string, ScriptRewrite> $scripts  The rewrites, by the name of the script
     */
    private function rewriteComposer(MigrationReport $report, array $packages, array $scripts, bool $relocated = true): ManifestChanges
    {
        $none = new ManifestChanges(relocated: $relocated);
        $composerManifestPath = $report->projectRoot . DIRECTORY_SEPARATOR . 'composer.json';

        if (! is_file($composerManifestPath)) {
            return $none;
        }

        $raw = file_get_contents($composerManifestPath);

        if (false === $raw) {
            return $none;
        }

        $composer = json_decode($raw, false, flags: JSON_THROW_ON_ERROR);

        if (! $composer instanceof stdClass) {
            return $none;
        }

        $removed = $this->dropDevPackages($composer, $packages);
        $rewritten = $this->rewriteScripts($composer, $scripts);

        if ([] === $removed && [] === $rewritten) {
            return $none;
        }

        $encoded = json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (false === $encoded) {
            return $none;
        }

        file_put_contents($composerManifestPath, $this->reindent($encoded, $raw) . PHP_EOL);

        return new ManifestChanges($removed, $rewritten, $relocated);
    }

    /**
     * Remove the packages from the require-dev of the manifest, and name those it held.
     *
     * @param list<string> $packages
     *
     * @return list<string>
     */
    private function dropDevPackages(stdClass $composer, array $packages): array
    {
        $removed = [];
        $requireDev = $composer->{'require-dev'} ?? null;

        if (! $requireDev instanceof stdClass) {
            return $removed;
        }

        foreach ($packages as $package) {
            if (property_exists($requireDev, $package)) {
                unset($requireDev->{$package});
                $removed[] = $package;
            }
        }

        return $removed;
    }

    /**
     * Replace the definitions of the scripts the manifest already has, and name them.
     *
     * @param array<string, ScriptRewrite> $scripts
     *
     * @return list<string>
     */
    private function rewriteScripts(stdClass $composer, array $scripts): array
    {
        $rewritten = [];
        $definitions = $composer->scripts ?? null;

        if (! $definitions instanceof stdClass) {
            return $rewritten;
        }

        foreach ($scripts as $name => $rewrite) {
            if (property_exists($definitions, $name)) {
                $definitions->{$name} = $rewrite->to;
                $rewritten[] = $name;
            }
        }

        return $rewritten;
    }

    /**
     * Re-apply the original indentation (tabs, 2 or 4 spaces) so the rewrite
     * only shows the lines that actually changed. json_encode() always
     * indents with 4 spaces; only leading whitespace is converted.
     */
    private function reindent(string $encoded, string $original): string
    {
        if (1 !== preg_match('/^([ \t]+)"/m', $original, $match) || self::JSON_INDENT === $match[1]) {
            return $encoded;
        }

        return implode("\n", array_map(static fn(string $line): string => self::reindentLine($line, $match[1]), explode("\n", $encoded)));
    }

    private static function reindentLine(string $line, string $unit): string
    {
        $width = \strlen(self::JSON_INDENT);
        $levels = intdiv(strspn($line, ' '), $width);

        return str_repeat($unit, $levels) . substr($line, $levels * $width);
    }

    /** @param list<string> $relativePaths */
    private function removePaths(string $projectRoot, array $relativePaths): int
    {
        $removed = 0;

        foreach ($relativePaths as $relative) {
            $fullPath = $projectRoot . DIRECTORY_SEPARATOR . $relative;

            if (is_dir($fullPath) && ! is_link($fullPath)) {
                $this->removeRecursive($fullPath);
                ++$removed;
            } elseif (is_file($fullPath) || is_link($fullPath)) {
                unlink($fullPath);
                ++$removed;
            }
        }

        return $removed;
    }

    private function removeRecursive(string $directoryPath): void
    {
        DirectoryTree::remove($directoryPath);
    }
}
