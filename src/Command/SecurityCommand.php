<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\ValueObject\QualityTool;
use Override;

/**
 * Runs `composer audit` for known vulnerability scanning.
 *
 * @internal
 *
 * @since 1.0.0
 */
final class SecurityCommand extends AbstractCommand
{
    #[Override]
    public function name(): string
    {
        return 'security';
    }

    #[Override]
    public function description(): string
    {
        return 'Run composer audit for security vulnerabilities';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode security [composer audit options...]';
    }

    /** composer audit needs no .kcode/ tools, but must reach the container in --docker mode. */
    #[Override]
    public function requiresContainer(): bool
    {
        return true;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $this->banner('KaririCode Devkit — Security Audit');

        $result = $devkit->run(QualityTool::ComposerAudit, $arguments);

        $this->line($result->output());
        $this->line();

        if ($result->success) {
            $this->info(\sprintf('Composer audit passed under its configured policy (%.2fs)', $result->elapsedSeconds));
        } else {
            $this->error(\sprintf('Audit did not pass (findings or operational failure; %.2fs)', $result->elapsedSeconds));
        }

        return $result->exitCode;
    }
}
