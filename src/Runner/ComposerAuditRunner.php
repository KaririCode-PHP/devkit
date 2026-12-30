<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Runner;

use KaririCode\Devkit\Core\ComposerResolver;
use KaririCode\Devkit\Core\ExecutableSearch;
use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\ValueObject\QualityTool;
use Override;

/**
 * Runs `composer audit` for known vulnerability scanning.
 *
 * Unlike other runners, this invokes the `composer` binary directly
 * and does not require a generated config file. On the host it runs the
 * Composer that `COMPOSER_BINARY` names, then `composer` on PATH, then
 * the vendor binary (ADR-023).
 *
 * @internal
 *
 * @since 1.0.0
 */
final class ComposerAuditRunner extends AbstractToolRunner
{
    #[Override]
    public function tool(): QualityTool
    {
        return QualityTool::ComposerAudit;
    }

    #[Override]
    protected function vendorBin(): string
    {
        return 'vendor/bin/composer';
    }

    #[Override]
    protected function defaultArguments(): array
    {
        return ['audit', '--format=plain', TerminalOutput::colorEnabled(\STDOUT) ? '--ansi' : '--no-ansi'];
    }

    /**
     * Composer is typically global — override binary resolution
     * to prefer the configured or global `composer` before vendor path.
     */
    #[Override]
    protected function binary(): ?string
    {
        // Inside the PHP container Composer is always on PATH.
        if ($this->executor->isContainerized()) {
            return 'composer';
        }

        return ComposerResolver::configured() ?? ExecutableSearch::onPath('composer') ?? parent::binary();
    }
}
