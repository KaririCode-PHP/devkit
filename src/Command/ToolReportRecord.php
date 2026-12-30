<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\ValueObject\ToolResult;

/**
 * Writes the JSON document a quality command prints with `--json`: one entry per tool, in the order of the run,
 * then the tools that did not run. The output of a tool is kept whole, without terminal colour codes.
 *
 * @internal
 */
final readonly class ToolReportRecord
{
    /**
     * @param string $command The kcode command that ran the tools
     * @param int $exitCode The exit code the command returns
     * @param list<ToolResult> $results The tools that ran, in the order of the run
     * @param array<string, string> $skipped The tools that did not run, each with the reason; empty when it is not installed
     *
     * @return array<string, mixed>
     */
    public static function fields(string $command, int $exitCode, array $results, array $skipped = []): array
    {
        $tools = array_map(self::entry(...), $results);

        foreach ($skipped as $tool => $reason) {
            $tools[] = ['tool' => $tool, 'status' => 'skipped', 'exit_code' => null, 'seconds' => 0.0, 'output' => $reason];
        }

        return [
            'schema_version' => '1.0',
            'command' => $command,
            'passed' => 0 === $exitCode,
            'exit_code' => $exitCode,
            'total_seconds' => round(array_sum(array_map(static fn(ToolResult $result): float => $result->elapsedSeconds, $results)), 3),
            'tools' => $tools,
        ];
    }

    /** @return array<string, mixed> */
    private static function entry(ToolResult $result): array
    {
        return [
            'tool' => $result->toolName,
            'status' => $result->success ? 'passed' : 'failed',
            'exit_code' => $result->exitCode,
            'seconds' => round($result->elapsedSeconds, 3),
            'output' => trim(TerminalOutput::plain($result->stdout . "\n" . $result->stderr)),
        ];
    }
}
