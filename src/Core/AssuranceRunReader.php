<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Security\PackageVersion;
use KaririCode\Devkit\Security\ScannedSource;

/**
 * Reads the run an assurance summary describes, and refuses one that contradicts itself. It does not look for fields that
 * are missing, unknown or out of place: AssuranceSummary compares the bytes of the document with the ones of the run.
 *
 * @internal
 */
final class AssuranceRunReader
{
    private const string DIGEST = '/\A[0-9a-f]{64}\z/';

    /** @param array<array-key, mixed> $input */
    public static function read(array $input): ?AssuranceRun
    {
        $source = self::source(self::section($input, 'context'));
        $plan = self::plan(self::text($input, 'profile'), self::section($input, 'policy'));
        $tools = self::tools(self::section($input, 'tools'));
        if (! $source instanceof ScannedSource || ! $plan instanceof AssurancePlan || ! $tools instanceof AssuranceTools) {
            return null;
        }
        $results = self::results(Decoded::arrays($input['results'] ?? null), $plan->controls);

        return null === $results ? null : new AssuranceRun(Decoded::string(self::section($input, 'project')['name'] ?? null), $source, $plan, $results, $tools);
    }

    /**
     * The object a field holds; empty when it holds none.
     *
     * @param array<array-key, mixed> $input
     *
     * @return array<array-key, mixed>
     */
    private static function section(array $input, string $field): array
    {
        return Decoded::array($input[$field] ?? null) ?? [];
    }

    /**
     * The text a field holds; empty when it holds none.
     *
     * @param array<array-key, mixed> $input
     */
    private static function text(array $input, string $field): string
    {
        return Decoded::string($input[$field] ?? null) ?? '';
    }

    /** @param array<array-key, mixed> $input */
    private static function source(array $input): ?ScannedSource
    {
        $dirty = Decoded::bool($input['dirty'] ?? null);

        return null === $dirty ? null : new ScannedSource(self::text($input, 'revision'), self::text($input, 'source_sha256'), $dirty);
    }

    /** @param array<array-key, mixed> $policy */
    private static function plan(string $profile, array $policy): ?AssurancePlan
    {
        $selected = AssuranceProfile::tryFrom($profile);
        $controls = self::controls(Decoded::arrays($policy['controls'] ?? null));
        $disabled = null === $controls ? null : self::disabled(Decoded::strings($policy['disabled'] ?? null), array_keys($controls));

        return ! $selected instanceof AssuranceProfile || null === $controls || null === $disabled ? null : new AssurancePlan($selected, array_values($controls), $disabled);
    }

    /**
     * @param list<array<array-key, mixed>> $entries
     *
     * @return array<string, PlannedControl>|null Each control once
     */
    private static function controls(array $entries): ?array
    {
        $controls = [];
        foreach ($entries as $entry) {
            $planned = self::control($entry);
            if (! $planned instanceof PlannedControl || isset($controls[$planned->control->value])) {
                return null;
            }
            $controls[$planned->control->value] = $planned;
        }

        return $controls;
    }

    /** @param array<array-key, mixed> $entry */
    private static function control(array $entry): ?PlannedControl
    {
        $control = AssuranceControl::tryFrom(self::text($entry, 'id'));
        $command = Decoded::stringList($entry['command'] ?? null);
        $required = Decoded::bool($entry['required'] ?? null);
        $origin = ControlOrigin::tryFrom(self::text($entry, 'origin'));

        return ! $control instanceof AssuranceControl || null === $command || null === $required || ! $origin instanceof ControlOrigin ? null : new PlannedControl($control, $command, $required, $origin);
    }

    /**
     * @param list<string> $names
     * @param list<string> $selected
     *
     * @return list<AssuranceControl>|null Each control once, and none that is selected
     */
    private static function disabled(array $names, array $selected): ?array
    {
        $disabled = [];
        foreach (array_diff(array_unique($names), $selected) as $name) {
            $control = AssuranceControl::tryFrom($name);
            if ($control instanceof AssuranceControl) {
                $disabled[] = $control;
            }
        }

        return \count($disabled) === \count($names) ? $disabled : null;
    }

    /**
     * @param list<array<array-key, mixed>> $entries
     * @param list<PlannedControl>          $controls
     *
     * @return list<ControlResult>|null One for each control, in the order of the plan
     */
    private static function results(array $entries, array $controls): ?array
    {
        if (\count($entries) !== \count($controls)) {
            return null;
        }
        $results = array_filter(array_map(self::result(...), $entries, $controls));

        return \count($results) === \count($controls) ? array_values($results) : null;
    }

    /** @param array<array-key, mixed> $entry */
    private static function result(array $entry, PlannedControl $planned): ?ControlResult
    {
        $reason = ControlReason::tryFrom(self::text($entry, 'reason'));
        $duration = Decoded::int($entry['duration_ms'] ?? null);
        $evidence = self::evidence(Decoded::arrays($entry['evidence'] ?? null), $planned->control->reports());
        if (! $reason instanceof ControlReason || null === $duration || null === $evidence) {
            return null;
        }

        // A control that completed left every report it writes.
        return $reason->status()->isCompleted() && \count($evidence) !== \count($planned->control->reports())
            ? null
            : new ControlResult($planned->control, $reason, Decoded::int($entry['exit_code'] ?? null), $duration, $evidence);
    }

    /**
     * @param list<array<array-key, mixed>> $entries
     * @param list<ReportFile>              $files   The reports of the control: a name outside them would let a summary point anywhere
     *
     * @return list<RecordedReport>|null Each report once
     */
    private static function evidence(array $entries, array $files): ?array
    {
        $evidence = [];
        foreach ($entries as $entry) {
            $report = self::report($entry);
            if (! $report instanceof RecordedReport || ! \in_array($report->file, $files, true) || isset($evidence[$report->file->value])) {
                return null;
            }
            $evidence[$report->file->value] = $report;
        }

        return array_values($evidence);
    }

    /** @param array<array-key, mixed> $entry */
    private static function report(array $entry): ?RecordedReport
    {
        $file = ReportFile::tryFrom(self::text($entry, 'file'));
        $sha256 = self::text($entry, 'sha256');
        $bytes = Decoded::int($entry['bytes'] ?? null);
        if (! $file instanceof ReportFile || 1 !== preg_match(self::DIGEST, $sha256) || null === $bytes || $bytes < 0 || $bytes > ReportFile::MAX_BYTES) {
            return null;
        }

        return new RecordedReport($file, $sha256, $bytes);
    }

    /** @param array<array-key, mixed> $input */
    private static function tools(array $input): ?AssuranceTools
    {
        $execution = AssuranceExecution::tryFrom(self::text($input, 'execution'));
        $lock = Decoded::string($input['toolchain_lock_sha256'] ?? null);
        if (! $execution instanceof AssuranceExecution || (null !== $lock && 1 !== preg_match(self::DIGEST, $lock))) {
            return null;
        }

        return new AssuranceTools(self::text($input, 'kcode'), self::text($input, 'php'), $execution, $lock, self::packages(Decoded::arrays($input['packages'] ?? null)));
    }

    /**
     * @param list<array<array-key, mixed>> $entries
     *
     * @return list<PackageVersion>
     */
    private static function packages(array $entries): array
    {
        return array_map(static fn(array $entry): PackageVersion => new PackageVersion(self::text($entry, 'name'), self::text($entry, 'version')), $entries);
    }
}
