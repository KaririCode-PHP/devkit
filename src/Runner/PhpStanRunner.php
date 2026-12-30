<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Runner;

use KaririCode\Devkit\Core\RootConfigs;
use KaririCode\Devkit\ValueObject\QualityTool;
use Override;

/**
 * Analyses the source of the project with PHPStan.
 *
 * Its configuration is the generated `.kcode/phpstan.neon`, unless devkit.php sets `root_configs` and the project has
 * one at its root (ADR-009).
 *
 * @internal
 *
 * @since 1.0.0
 */
final class PhpStanRunner extends AbstractToolRunner
{
    #[Override]
    public function tool(): QualityTool
    {
        return QualityTool::PhpStan;
    }

    #[Override]
    protected function vendorBin(): string
    {
        return 'vendor/bin/phpstan';
    }

    #[Override]
    protected function defaultArguments(): array
    {
        return [
            'analyse',
            '--configuration',
            $this->configFile('phpstan.neon', ...RootConfigs::PHPSTAN),
            '--no-progress',
            '--memory-limit=1G',
        ];
    }
}
