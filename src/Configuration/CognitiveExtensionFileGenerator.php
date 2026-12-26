<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Configuration;

use KaririCode\Devkit\Contract\ConfigGenerator;
use KaririCode\Devkit\Core\BundledFiles;
use KaririCode\Devkit\Core\ProjectContext;
use KaririCode\Devkit\Exception\QualityScriptWorkspaceException;
use Override;

/**
 * Materializes the first-party PHPStan extension for explicitly migrated root
 * configurations, through the existing toolchain configuration lifecycle.
 */
final readonly class CognitiveExtensionFileGenerator implements ConfigGenerator
{
    public const array FILES = [
        'CognitiveComplexity.php',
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
        $content = BundledFiles::script($this->outputPath());
        if ('' === $content) {
            throw QualityScriptWorkspaceException::materializationFailed();
        }

        return $content;
    }
}
