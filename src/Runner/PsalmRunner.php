<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Runner;

use KaririCode\Devkit\Core\RootConfigs;
use KaririCode\Devkit\ValueObject\QualityTool;
use Override;

/**
 * Analyses the source of the project with Psalm.
 *
 * Its configuration is the generated `.kcode/psalm.xml`, unless devkit.php sets `root_configs` and the project has one
 * at its root (ADR-009).
 *
 * @internal
 *
 * @since 1.0.0
 */
final class PsalmRunner extends AbstractToolRunner
{
    #[Override]
    public function tool(): QualityTool
    {
        return QualityTool::Psalm;
    }

    #[Override]
    protected function vendorBin(): string
    {
        return 'vendor/bin/psalm';
    }

    #[Override]
    protected function defaultArguments(): array
    {
        return [
            '--config',
            $this->configFile('psalm.xml', ...RootConfigs::PSALM),
            '--no-progress',
            '--show-info=false',
        ];
    }
}
