<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Runner;

use KaririCode\Devkit\Core\RootConfigs;
use KaririCode\Devkit\ValueObject\QualityTool;
use Override;

/**
 * Runs Psalm with the root config when present, else the generated `.kcode/psalm.xml`.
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
