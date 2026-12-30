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
        return 'kcode security [--json] [composer audit options...]';
    }

    /** composer audit needs no .kcode/ tools, but must reach the container in --docker mode. */
    #[Override]
    public function requiresContainer(): bool
    {
        return true;
    }

    #[Override]
    public function supportsJson(): bool
    {
        return true;
    }

    #[Override]
    public function failed(array $arguments, int $status): int
    {
        return \in_array('--json', $arguments, true)
            ? $this->printToolReport($this->name(), 2, [], [$this->name() => 'Check could not complete. See standard error.'])
            : 2;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $json = $this->hasFlag($arguments, '--json');
        if (! $json) {
            $this->banner('KaririCode Devkit — Security Audit');
        }

        $result = $devkit->run(QualityTool::ComposerAudit, $this->passthrough($arguments, ['--json']));
        if ($json) {
            $status = match ($result->exitCode) {
                0 => 0,
                1, 2, 3 => 1,
                default => 2,
            };

            return $this->printToolReport($this->name(), $status, [$result]);
        }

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
