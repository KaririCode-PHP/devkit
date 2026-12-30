<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes a run of the examples as the document of `docs:examples:run --json` (schema 1.0).
 *
 * @internal
 */
final class ExampleRunRecord
{
    /** @return array<string, mixed> */
    public static function fields(ExampleRunReport $report): array
    {
        $examples = \count($report->outcomes);
        $skipped = $report->count(ExampleStatus::Skipped);

        return [
            'schemaVersion' => '1.0',
            'status' => $report->status->value,
            'message' => $report->message,
            'timeoutSeconds' => $report->timeoutSeconds,
            'summary' => [
                'examples' => $examples,
                'run' => $examples - $skipped,
                'skipped' => $skipped,
                'passed' => $report->count(ExampleStatus::Passed),
                'failed' => $report->failures(),
            ],
            'examples' => array_map(self::outcome(...), $report->outcomes),
        ];
    }

    /** @return array<string, mixed> */
    private static function outcome(ExampleOutcome $outcome): array
    {
        return [
            'path' => $outcome->example->path,
            'line' => $outcome->example->line,
            'status' => $outcome->status->value,
            'exitCode' => $outcome->exitCode,
            'elapsedSeconds' => $outcome->elapsedSeconds,
            'output' => $outcome->output,
        ];
    }
}
