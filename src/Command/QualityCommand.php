<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\ValueObject\ToolResult;
use Override;

/**
 * Full quality pipeline: cs-check → phpstan → psalm → phpunit.
 *
 * @internal
 *
 * @since 1.0.0
 */
final class QualityCommand extends AbstractCommand
{
    /** A step that depends on the project, not on the toolchain: absent, it is neither a pass nor a missing tool. */
    private const array NOT_APPLICABLE = ['config-providers' => 'does not apply: no class of the source implements ConfigProvider'];

    #[Override]
    public function name(): string
    {
        return 'quality';
    }

    #[Override]
    public function description(): string
    {
        return 'Full pipeline: cs:check → analyse → config:providers → test';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode quality [--json]';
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
        if ($this->hasFlag($arguments, '--json')) {
            $report = $devkit->quality();
            $missing = array_filter(Devkit::QUALITY_TOOLS, static fn(string $tool): bool => ! $devkit->isToolAvailable($tool));
            $skipped = [...array_fill_keys($missing, ''), ...array_intersect_key(self::NOT_APPLICABLE, array_flip($missing))];

            return $this->printToolReport($this->name(), $report->passed ? 0 : 1, $report->results, $skipped);
        }

        $this->banner('KaririCode Devkit — Quality Pipeline');

        $report = $devkit->quality();

        foreach ($report->results as $result) {
            $this->renderToolResult($result);
        }

        if (! $devkit->isToolAvailable('config-providers')) {
            $this->line('- config-providers ' . self::NOT_APPLICABLE['config-providers']);
        }

        // Summary
        $this->line();

        if ($report->passed) {
            $this->info(\sprintf(
                'All %d tool(s) passed (%.2fs total)',
                \count($report->results),
                $report->totalSeconds,
            ));

            return 0;
        }

        $this->error(\sprintf(
            '%d of %d tool(s) failed (%.2fs total)',
            $report->failureCount,
            \count($report->results),
            $report->totalSeconds,
        ));

        foreach ($report->failures() as $failure) {
            $this->error("  └─ {$failure->toolName} (exit {$failure->exitCode})");
        }

        return 1;
    }

    private function renderToolResult(ToolResult $result): void
    {
        if ($result->success) {
            $this->info(\sprintf(
                '%s passed (%.2fs)',
                $result->toolName,
                $result->elapsedSeconds,
            ));
        } else {
            $this->error(\sprintf(
                '%s failed — exit code %d (%.2fs)',
                $result->toolName,
                $result->exitCode,
                $result->elapsedSeconds,
            ));
            $this->line($result->output());
        }

        $this->line();
    }
}
