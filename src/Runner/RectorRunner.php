<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Runner;

use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\ValueObject\QualityTool;
use Override;

/**
 * Shows what Rector would change in the project, without changing it; RectorApplyRunner writes the changes.
 *
 * Its configuration is the generated `.kcode/rector.php`, unless devkit.php sets `root_configs` and the project has one
 * at its root (ADR-009).
 *
 * @internal
 *
 * @since 1.0.0
 */
final class RectorRunner extends AbstractToolRunner
{
    #[Override]
    public function tool(): QualityTool
    {
        return QualityTool::Rector;
    }

    #[Override]
    protected function vendorBin(): string
    {
        return 'vendor/bin/rector';
    }

    #[Override]
    protected function defaultArguments(): array
    {
        return [
            'process',
            '--config',
            $this->configFile('rector.php', 'rector.php'),
            '--dry-run',
            TerminalOutput::colorEnabled(\STDOUT) ? '--ansi' : '--no-ansi',
        ];
    }
}
