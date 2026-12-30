<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use Override;

/**
 * Runs Rector. Default: dry-run preview. Pass `--fix` to apply changes.
 *
 * @internal
 *
 * @since 1.0.0
 */
final class RectorCommand extends AbstractCommand
{
    #[Override]
    public function name(): string
    {
        return 'rector';
    }

    #[Override]
    public function description(): string
    {
        return 'Run Rector (--fix to apply changes)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode rector [--fix] [--json] [Rector options...]';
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
        $apply = $this->hasFlag($arguments, '--fix', '--apply');
        $json = $this->hasFlag($arguments, '--json');
        $mode = $apply ? 'applying' : 'previewing';

        if (! $json) {
            $this->banner("KaririCode Devkit — Rector ({$mode})");
        }

        $passthrough = $this->passthrough($arguments, ['--fix', '--apply', '--json']);

        // RectorRunner defaults to --dry-run (preview only).
        // RectorApplyRunner runs without --dry-run (applies changes).
        $result = $apply
            ? $devkit->run('rector-apply', $passthrough)
            : $devkit->run('rector', $passthrough);

        if ($json) {
            return $this->printToolReport($this->name(), $result->exitCode, [$result]);
        }

        $this->line($result->output());
        $this->line();

        if ($result->success) {
            $this->info(\sprintf('Rector %s (%.2fs)', $apply ? 'applied' : 'clean', $result->elapsedSeconds));
        } else {
            $this->error(\sprintf('Rector found issues (%.2fs)', $result->elapsedSeconds));
        }

        return $result->exitCode;
    }
}
