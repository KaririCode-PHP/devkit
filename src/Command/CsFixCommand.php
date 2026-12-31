<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\ValueObject\QualityTool;
use Override;

/**
 * Fixes the code style of the project with PHP-CS-Fixer, or with `--check` only reports it.
 *
 * @internal
 *
 * @since 1.0.0
 */
final class CsFixCommand extends AbstractCommand
{
    #[Override]
    public function name(): string
    {
        return 'cs:fix';
    }

    #[Override]
    public function description(): string
    {
        return 'Fix code style (--check for dry-run)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode cs:fix [--check] [--json] [PHP-CS-Fixer options...]';
    }

    #[Override]
    public function requiresToolchain(): bool
    {
        return true;
    }

    #[Override]
    public function supportsJson(): bool
    {
        return true;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $dryRun = $this->hasFlag($arguments, '--check', '--dry-run');
        $json = $this->hasFlag($arguments, '--json');
        $mode = $dryRun ? 'checking' : 'fixing';

        if (! $json) {
            $this->banner("KaririCode Devkit — CS {$mode}");
        }

        $extraArgs = $dryRun ? ['--dry-run'] : [];
        $passthrough = $this->passthrough($arguments, ['--check', '--dry-run', '--json']);

        $result = $devkit->run(QualityTool::CsFixer, [...$extraArgs, ...$passthrough]);

        if ($json) {
            return $this->printToolReport($this->name(), $result->exitCode, [$result]);
        }

        $this->line($result->output());
        $this->line();

        if ($result->success) {
            $this->info(\sprintf('Code style %s (%.2fs)', $dryRun ? 'OK' : 'fixed', $result->elapsedSeconds));
        } else {
            $this->error(\sprintf('Code style issues found (%.2fs)', $result->elapsedSeconds));
        }

        return $result->exitCode;
    }
}
