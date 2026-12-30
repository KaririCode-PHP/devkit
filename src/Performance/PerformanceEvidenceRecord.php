<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Projects the evidence of a performance command into its JSON document (schema 1.0): the command, the revision,
 * the verdict, the findings in canonical order and the metrics of the command, sealed by the SHA-256 of the rest.
 *
 * @internal
 */
final class PerformanceEvidenceRecord
{
    /** @return array<string, mixed> */
    public static function fields(PerformanceEvidence $evidence): array
    {
        $outcome = $evidence->outcome;
        $status = $outcome->status();
        [$command, $findings, $metrics] = $outcome instanceof AuditOutcome
            ? ['perf:audit', PerformanceFindingSet::normalize($outcome->evaluation->blocking), self::audit($outcome)]
            : ['perf:cachegrind', [], self::instructions($outcome)];
        $fields = [
            'schema_version' => '1.0',
            'command' => $command,
            'revision' => $evidence->revision,
            'php_version' => \PHP_VERSION,
            'status' => $status->value,
            'exit_code' => $status->exitCode(),
            'findings_count' => \count($findings),
            'findings' => array_map(PerformanceFindingRecord::fields(...), $findings),
            'metrics' => $metrics,
        ];
        $fields['evidence_sha256'] = hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return $fields;
    }

    /** @return array<string, mixed> */
    private static function audit(AuditOutcome $outcome): array
    {
        return [
            'scope' => $outcome->scan->scope,
            'files_scanned' => $outcome->scan->filesScanned,
            'duration_ms' => $outcome->scan->durationMs,
            'accepted_by_baseline' => $outcome->evaluation->accepted,
            'stale_baseline' => $outcome->evaluation->staleBaseline,
            'parse_errors' => $outcome->scan->parseErrors,
        ];
    }

    /** @return array<string, mixed> */
    private static function instructions(InstructionOutcome $outcome): array
    {
        return [
            'measured_php_version' => $outcome->measuredPhpVersion,
            'baseline_php_version' => $outcome->baselinePhpVersion,
            'tolerance' => $outcome->tolerance,
            'lanes' => array_map(self::lane(...), $outcome->lanes),
        ];
    }

    /** @return array<string, mixed> */
    private static function lane(LaneComparison $lane): array
    {
        return [
            'benchmark' => $lane->benchmark,
            'mode' => $lane->pass->mode->value,
            'instructions' => $lane->pass->instructions,
            'gc_runs' => [$lane->pass->shorter->record->gcRuns, $lane->pass->longer->record->gcRuns],
            'ratio' => $lane->ratio,
            'baseline' => $lane->baseline,
            'change' => $lane->change,
            'verdict' => $lane->verdict->value,
        ];
    }
}
