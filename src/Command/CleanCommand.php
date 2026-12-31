<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use Override;

/**
 * Empties `.kcode/build/`: the caches, the coverage and the reports of the tools.
 *
 * `--all` removes the whole `.kcode/` directory: the configurations, the installed toolchain and the build output.
 * kcode creates it again on the next run.
 *
 * @internal
 *
 * @since 1.0.0
 */
final class CleanCommand extends AbstractCommand
{
    #[Override]
    public function name(): string
    {
        return 'clean';
    }

    #[Override]
    public function description(): string
    {
        return 'Remove .kcode/build/ (--all removes the whole .kcode/)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode clean [--all]';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $this->banner('KaririCode Devkit — Clean');

        if ($this->hasFlag($arguments, '--all')) {
            $devkit->purge();
            $this->info('Removed .kcode/ — it is recreated on the next kcode run.');

            return 0;
        }

        $devkit->clean();

        $this->info('Build directory cleaned: .kcode/build/');

        return 0;
    }
}
