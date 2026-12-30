<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\ValueObject\ToolResult;

/**
 * The JSON document a quality command prints with `--json`: one entry per tool, in the order of the run,
 * then the tools that did not run. The output of a tool is kept whole, without terminal colour codes.
 *
 * @internal
 *
 * @phpstan-type ToolEntry array{tool: string, status: 'passed'|'failed'|'skipped', exit_code: int|null, seconds: float, output: string}
 * @phpstan-type Document array{schema_version: string, command: string, passed: bool, exit_code: int, total_seconds: float, tools: list<ToolEntry>}
 */
final class ToolReport
{
    public const string SCHEMA_VERSION = '1.0';

    /** Control sequences a terminal interprets: colours, cursor movement and the like. */
    private const string TERMINAL_SEQUENCE = '/\x1b\[[0-9;?]*[ -\/]*[@-~]/';

    /**
     * @param string $command The kcode command that ran the tools
     * @param int $exitCode The exit code the command returns
     * @param list<ToolResult> $results The tools that ran, in the order of the run
     * @param array<string, string> $skipped The tools that did not run, each with the reason; empty when it is not installed
     * @return Document
     */
    public static function document(string $command, int $exitCode, array $results, array $skipped = []): array
    {
        $tools = array_map(self::entry(...), $results);

        foreach ($skipped as $tool => $reason) {
            $tools[] = ['tool' => $tool, 'status' => 'skipped', 'exit_code' => null, 'seconds' => 0.0, 'output' => $reason];
        }

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'command' => $command,
            'passed' => 0 === $exitCode,
            'exit_code' => $exitCode,
            'total_seconds' => round(array_sum(array_map(static fn(ToolResult $result): float => $result->elapsedSeconds, $results)), 3),
            'tools' => $tools,
        ];
    }

    /** Text without the control sequences a terminal interprets. */
    public static function plain(string $text): string
    {
        return (string) preg_replace(self::TERMINAL_SEQUENCE, '', $text);
    }

    /** @return ToolEntry */
    private static function entry(ToolResult $result): array
    {
        return [
            'tool' => $result->toolName,
            'status' => $result->success ? 'passed' : 'failed',
            'exit_code' => $result->exitCode,
            'seconds' => round($result->elapsedSeconds, 3),
            'output' => trim(self::plain($result->stdout . "\n" . $result->stderr)),
        ];
    }
}
