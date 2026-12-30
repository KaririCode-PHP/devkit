<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Configuration;

use KaririCode\Devkit\Contract\ConfigGenerator;
use KaririCode\Devkit\Core\BundledFiles;
use KaririCode\Devkit\Core\ProjectContext;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Exception\QualityScriptWorkspaceException;
use KaririCode\Devkit\Performance\ComplexityLaneContext;
use Override;

/**
 * Materializes the first-party PHPStan extension for explicitly migrated root
 * configurations, through the existing toolchain configuration lifecycle.
 *
 * @internal
 */
final readonly class CognitiveExtensionFileGenerator implements ConfigGenerator
{
    public const array FILES = [
        'CognitiveComplexity.php',
        'LegacyCognitiveTransport.php',
        'legacy-manifest.json',
        'legacy-lanes.json',
        'LegacyClassComplexity.php',
        'MethodComplexityRule.php',
        'LegacyClassComplexityRule.php',
        'bootstrap.php',
        'extension.neon',
    ];

    public function __construct(private string $file)
    {
        if (! \in_array($file, self::FILES, true)) {
            throw QualityScriptWorkspaceException::materializationFailed();
        }
    }

    #[Override]
    public function toolName(): string
    {
        return 'cognitive-extension-' . $this->file;
    }

    #[Override]
    public function outputPath(): string
    {
        return 'cognitive/' . $this->file;
    }

    #[Override]
    public function generate(ProjectContext $context): string
    {
        $content = match ($this->file) {
            'legacy-manifest.json' => Specification::bundled()->manifest,
            'legacy-lanes.json' => ComplexityLaneContext::document($context),
            default => BundledFiles::script($this->outputPath()),
        };
        if ('' === $content) {
            throw QualityScriptWorkspaceException::materializationFailed();
        }

        return $content;
    }
}
