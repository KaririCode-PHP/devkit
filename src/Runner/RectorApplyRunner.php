<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Runner;

use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\ValueObject\QualityTool;
use Override;

/**
 * Runs Rector without --dry-run, applying all changes.
 *
 * Used by FormatCommand and RectorCommand (with --fix) to actually write
 * the changes to disk, as opposed to RectorRunner which only previews.
 *
 * @internal
 *
 * @since 1.0.0
 */
final class RectorApplyRunner extends AbstractToolRunner
{
    #[Override]
    public function tool(): QualityTool
    {
        return QualityTool::RectorApply;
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
            TerminalOutput::colorEnabled(\STDOUT) ? '--ansi' : '--no-ansi',
        ];
    }
}
