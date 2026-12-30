<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Runner;

use KaririCode\Devkit\Core\ComposerResolver;
use KaririCode\Devkit\Core\ExecutableSearch;
use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\ValueObject\QualityTool;
use Override;

/**
 * Runs `composer audit`, which says whether a dependency of the project has a known vulnerability.
 *
 * Composer needs no generated configuration. On the host it is the one that `COMPOSER_BINARY` names, then `composer` on
 * PATH, then the binary of a vendor directory (ADR-023).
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
