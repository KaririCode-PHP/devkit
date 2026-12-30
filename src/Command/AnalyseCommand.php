<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\ValueObject\QualityTool;
use KaririCode\Devkit\ValueObject\ToolResult;
use Override;

/**
 * Analyses the source of the project with PHPStan and Psalm, and skips one that is not installed.
 *
 * @internal
 *
 * @since 1.0.0
 */
final class AnalyseCommand extends AbstractCommand
{
    /** The analysers, in the order they run. */
    private const array TOOLS = [QualityTool::PhpStan, QualityTool::Psalm];

    #[Override]
    public function name(): string
    {
        return 'analyse';
    }

    #[Override]
    public function description(): string
    {
        return 'Run static analysis (PHPStan + Psalm)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode analyse [--json]';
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
            return $this->analyseToJson($devkit, $this->passthrough($arguments, ['--json']));
        }

        $this->banner('KaririCode Devkit — Analyse');

        $exitCode = 0;

        foreach (self::TOOLS as $tool) {
            if (! $devkit->isToolAvailable($tool)) {
                $this->warning("{$tool->value} not available — skipping");

                continue;
            }

            $this->line("\033[1m▸ Running {$tool->value}…\033[0m");
            $result = $devkit->run($tool, $arguments);
            $this->line($result->output());

            if ($result->success) {
                $this->info(\sprintf('%s passed (%.2fs)', $tool->value, $result->elapsedSeconds));
            } else {
                $this->error(\sprintf('%s failed — exit code %d (%.2fs)', $tool->value, $result->exitCode, $result->elapsedSeconds));
                $exitCode = max($exitCode, $result->exitCode);
            }

            $this->line();
        }

        return $exitCode;
    }

    /**
     * Run every installed analyser and print one JSON report; the exit code is the highest of the analysers.
     *
     * @param list<string> $arguments Forwarded to both analysers
     */
    private function analyseToJson(Devkit $devkit, array $arguments): int
    {
        $results = [];
        $skipped = [];

        foreach (self::TOOLS as $tool) {
            if ($devkit->isToolAvailable($tool)) {
                $results[] = $devkit->run($tool, $arguments);
            } else {
                $skipped[$tool->value] = '';
            }
        }

        $exitCode = array_reduce($results, static fn(int $highest, ToolResult $result): int => max($highest, $result->exitCode), 0);

        return $this->printToolReport($this->name(), $exitCode, $results, $skipped);
    }
}
