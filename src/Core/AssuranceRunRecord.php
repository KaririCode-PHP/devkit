<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Security\PackageVersion;
use KaririCode\Devkit\Security\ScannedSource;

/**
 * Projects an assurance run into the fields of its summary, schema 1.0. The console report of `kcode assure --json` uses
 * the same form for the parts the two share.
 *
 * @internal
 */
final class AssuranceRunRecord
{
    private const array LIMITATIONS = [
        'The revision, the source digest and the state are declared by the caller; this run does not establish them.',
        'A control is judged by the exit status of its command. A tool that returns one status for findings and for its own failure is recorded as failed.',
        'Digests are consistency checks, not signatures. Carry the digest of this file apart from it.',
    ];

    /** @return array<string, mixed> */
    public static function fields(AssuranceRun $run): array
    {
        return [
            'schema_version' => '1.0',
            'project' => ['name' => $run->project],
            'context' => self::source($run->source),
            'profile' => $run->plan->profile->value,
            'policy' => self::policy($run->plan),
            'results' => self::results($run->results),
            'tools' => self::tools($run->tools),
            'decision' => self::decision($run->decision()),
            'limitations' => self::LIMITATIONS,
        ];
    }

    /** @return array<string, mixed> */
    public static function source(ScannedSource $source): array
    {
        return ['revision' => $source->revision->digits, 'source_sha256' => $source->sha256->digits, 'dirty' => $source->dirty];
    }

    /** @return array<string, mixed> */
    public static function policy(AssurancePlan $plan): array
    {
        return [
            'controls' => array_map(static fn(PlannedControl $planned): array => [
                'id' => $planned->control->value,
                'category' => $planned->control->category(),
                'command' => $planned->command,
                'required' => $planned->required,
                'origin' => $planned->origin->value,
            ], $plan->controls),
            'disabled' => array_map(static fn(AssuranceControl $control): string => $control->value, $plan->disabled),
        ];
    }

    /**
     * @param list<ControlResult> $results
     *
     * @return list<array<string, mixed>>
     */
    public static function results(array $results): array
    {
        return array_map(static fn(ControlResult $result): array => [
            'id' => $result->control->value,
            'status' => $result->reason->status()->value,
            'reason' => $result->reason->value,
            'exit_code' => $result->exitCode,
            'duration_ms' => $result->durationMs,
            'evidence' => array_map(static fn(RecordedReport $report): array => ['file' => $report->file->value, 'sha256' => $report->sha256->digits, 'bytes' => $report->bytes], $result->evidence),
        ], $results);
    }

    /** @return array<string, mixed> */
    public static function decision(AssuranceDecision $decision): array
    {
        return [
            'outcome' => $decision->outcome()->value,
            'reasons' => array_map(static fn(DecisionReason $reason): string => $reason->text(), $decision->reasons),
        ];
    }

    /** @return array<string, mixed> */
    private static function tools(AssuranceTools $tools): array
    {
        return [
            'kcode' => $tools->kcode,
            'php' => $tools->php,
            'execution' => $tools->execution->value,
            'toolchain_lock_sha256' => $tools->toolchainLockSha256?->digits,
            'packages' => array_map(static fn(PackageVersion $package): array => ['name' => $package->name, 'version' => $package->version], $tools->packages),
        ];
    }
}
