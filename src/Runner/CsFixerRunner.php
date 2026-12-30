<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Runner;

use KaririCode\Devkit\Core\RootConfigs;
use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\ValueObject\QualityTool;
use Override;

/**
 * Fixes the code style of the project with PHP-CS-Fixer, or only reports it when the caller adds `--dry-run`.
 *
 * Its configuration is the generated `.kcode/php-cs-fixer.php`, unless devkit.php sets `root_configs` and the project
 * has one at its root (ADR-009).
 *
 * @internal
 *
 * @since 1.0.0
 */
final class CsFixerRunner extends AbstractToolRunner
{
    #[Override]
    public function tool(): QualityTool
    {
        return QualityTool::CsFixer;
    }

    #[Override]
    protected function vendorBin(): string
    {
        return 'vendor/bin/php-cs-fixer';
    }

    #[Override]
    protected function defaultArguments(): array
    {
        return [
            'fix',
            '--config',
            $this->configFile('php-cs-fixer.php', ...RootConfigs::PHP_CS_FIXER),
            '--diff',
            TerminalOutput::colorEnabled(\STDOUT) ? '--ansi' : '--no-ansi',
        ];
    }
}
