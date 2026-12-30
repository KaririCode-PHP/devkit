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
    public function __construct(private CognitiveExtensionFile $file) {}

    #[Override]
    public function toolName(): string
    {
        return 'cognitive-extension-' . $this->file->value;
    }

    #[Override]
    public function outputPath(): string
    {
        return 'cognitive/' . $this->file->value;
    }

    #[Override]
    public function generate(ProjectContext $context): string
    {
        $content = match ($this->file) {
            CognitiveExtensionFile::Manifest => Specification::bundled()->manifest,
            CognitiveExtensionFile::Lanes => ComplexityLaneContext::document($context),
            default => BundledFiles::script($this->outputPath()),
        };
        if ('' === $content) {
            throw QualityScriptWorkspaceException::materializationFailed();
        }

        return $content;
    }
}
