<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\ValueObject\ToolResult;

/**
 * Holds how the command of a call ended and what it printed, within the sizes an agent can read.
 *
 * @internal
 */
final readonly class CallOutcome
{
    /** The output keeps at most its last 64 KiB. */
    public const int OUTPUT_LIMIT = 65_536;

    /** A JSON report larger than 512 KiB is left out, and the end of its text is the output. */
    public const int REPORT_LIMIT = 524_288;

    /**
     * @param string $output The text the command printed, without terminal colour codes; beside a report, its standard error only
     * @param bool $isTruncated Whether the beginning of the output was left out
     * @param array<array-key, mixed>|null $report The JSON document the command printed, when it prints one that fits
     */
    private function __construct(
        public int $exitCode,
        public bool $passed,
        public string $output,
        public bool $isTruncated,
        public ?array $report,
    ) {}

    public static function of(Tool $tool, ToolResult $result): self
    {
        $report = $tool->printsJson && \strlen($result->stdout) <= self::REPORT_LIMIT ? Decoded::array(json_decode($result->stdout, true)) : null;
        $output = trim(TerminalOutput::plain(null === $report ? $result->stdout . "\n" . $result->stderr : $result->stderr));
        $omitted = \strlen($output) - self::OUTPUT_LIMIT;

        return new self(
            exitCode: $result->exitCode,
            passed: $result->success,
            output: $omitted > 0 ? \sprintf("[%d bytes omitted]\n", $omitted) . substr($output, -self::OUTPUT_LIMIT) : $output,
            isTruncated: $omitted > 0,
            report: $report,
        );
    }
}
