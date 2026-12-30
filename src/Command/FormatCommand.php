<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\ValueObject\QualityTool;
use Override;

/**
 * Formats the project: fixes its code style with PHP-CS-Fixer, then applies the changes of Rector.
 *
 * @internal
 *
 * @since 1.0.0
 */
final class FormatCommand extends AbstractCommand
{
    #[Override]
    public function name(): string
    {
        return 'format';
    }

    #[Override]
    public function description(): string
    {
        return 'Apply all formatting (cs:fix + rector --fix)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode format [options for PHP-CS-Fixer and Rector...]';
    }

    #[Override]
    public function requiresToolchain(): bool
    {
        return true;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $this->banner('KaririCode Devkit — Format');

        $exitCode = 0;

        if ($devkit->isToolAvailable(QualityTool::CsFixer)) {
            $this->line("\033[1m▸ Running php-cs-fixer fix…\033[0m");
            $result = $devkit->run(QualityTool::CsFixer, $arguments);
            $this->line($result->output());

            if ($result->success) {
                $this->info(\sprintf('CS-Fixer done (%.2fs)', $result->elapsedSeconds));
            } else {
                $this->error(\sprintf('CS-Fixer failed (%.2fs)', $result->elapsedSeconds));
                $exitCode = $result->exitCode;
            }

            $this->line();
        }

        if ($devkit->isToolAvailable(QualityTool::RectorApply)) {
            $this->line("\033[1m▸ Running rector process…\033[0m");
            $result = $devkit->run(QualityTool::RectorApply, $arguments);
            $this->line($result->output());

            if ($result->success) {
                $this->info(\sprintf('Rector done (%.2fs)', $result->elapsedSeconds));
            } else {
                $this->error(\sprintf('Rector failed (%.2fs)', $result->elapsedSeconds));
                $exitCode = max($exitCode, $result->exitCode);
            }
        }

        return $exitCode;
    }
}
