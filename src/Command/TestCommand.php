<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\ValueObject\QualityTool;
use Override;

/**
 * Runs the tests of the project with PHPUnit.
 *
 * `--coverage` writes the HTML report to `.kcode/build/coverage/`, `--suite=<name>` selects a suite, and any other
 * argument goes to PHPUnit.
 *
 * @internal
 *
 * @since 1.0.0
 */
final class TestCommand extends AbstractCommand
{
    #[Override]
    public function name(): string
    {
        return 'test';
    }

    #[Override]
    public function description(): string
    {
        return 'Run PHPUnit tests';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode test [--coverage] [--suite=<name>] [--json] [PHPUnit options...]';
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
        $json = $this->hasFlag($arguments, '--json');

        if (! $json) {
            $this->banner('KaririCode Devkit — Test');
        }

        $extraArgs = [];

        if ($this->hasFlag($arguments, '--coverage')) {
            $extraArgs[] = '--coverage-html';
            $extraArgs[] = $devkit->context()->buildPath('coverage');
        }

        $suite = $this->option($arguments, 'suite');
        if (null !== $suite) {
            $extraArgs[] = '--testsuite';
            $extraArgs[] = $suite;
        }

        $passthrough = $this->passthrough($arguments, ['--coverage', '--json']);

        // Strip consumed --suite=X option (prefix match, not exact)
        $passthrough = array_values(array_filter(
            $passthrough,
            static fn(string $arg): bool => ! str_starts_with($arg, '--suite='),
        ));

        $allArgs = [...$extraArgs, ...$passthrough];

        $result = $devkit->run(QualityTool::PhpUnit, $allArgs);

        if ($json) {
            return $this->printToolReport($this->name(), $result->exitCode, [$result]);
        }

        $this->line($result->output());
        $this->line();

        if ($result->success) {
            $this->info(\sprintf('Tests passed (%.2fs)', $result->elapsedSeconds));
        } else {
            $this->error(\sprintf('Tests failed — exit code %d (%.2fs)', $result->exitCode, $result->elapsedSeconds));
        }

        return $result->exitCode;
    }
}
