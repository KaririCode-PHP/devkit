<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Runner;

use KaririCode\Devkit\Core\TerminalOutput;
use Override;

/**
 * Runs Rector with the root config when present, else the generated `.kcode/rector.php`.
 *
 * Default mode is `--dry-run`. Pass `--no-dry-run` via arguments to apply.
 *
 * @internal
 *
 * @since 1.0.0
 */
final class RectorRunner extends AbstractToolRunner
{
    #[Override]
    public function toolName(): string
    {
        return 'rector';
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
