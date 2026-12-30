<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\ValueObject\QualityTool;
use KaririCode\Devkit\ValueObject\ToolResult;
use Override;

/**
 * Runs every quality tool on the project as one verdict: the code style, PHPStan, Psalm, the check of the configuration
 * providers and PHPUnit.
 *
 * @internal
 *
 * @since 1.0.0
 */
final class QualityCommand extends AbstractCommand
{
    /** Why the step of the providers did not run: it depends on the project, so its absence is no missing tool. */
    private const string NO_PROVIDER = 'does not apply: no class of the source implements ConfigProvider';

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

            return $this->printToolReport($this->name(), $report->passed ? 0 : 1, $report->results, $this->skipped($devkit));
        }

        $this->banner('KaririCode Devkit — Quality Pipeline');

        $report = $devkit->quality();

        foreach ($report->results as $result) {
            $this->renderToolResult($result);
        }

        if (! $devkit->isToolAvailable(QualityTool::ConfigProviders)) {
            $this->line('- ' . QualityTool::ConfigProviders->value . ' ' . self::NO_PROVIDER);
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

    /** @return array<string, string> The steps that did not run, each with its reason; empty when the tool is not installed */
    private function skipped(Devkit $devkit): array
    {
        $skipped = [];
        foreach (Devkit::QUALITY_TOOLS as $tool) {
            if (! $devkit->isToolAvailable($tool)) {
                $skipped[$tool->value] = QualityTool::ConfigProviders === $tool ? self::NO_PROVIDER : '';
            }
        }

        return $skipped;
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
