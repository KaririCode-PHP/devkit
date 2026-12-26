<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Performance;

use stdClass;

/** Checks the exact static proof inventory, not just the number of findings. */
final class ProofScanReport
{
    /** @param list<int> $expectedLines */
    public static function matches(mixed $report, string $subject, string $rule, string $providerDigest, array $expectedLines): bool
    {
        if (! $report instanceof stdClass || [$subject] !== ($report->scope ?? null)
            || 1 !== ($report->files_scanned ?? null) || [] !== ($report->parse_errors ?? null)
            || ! \is_int($report->duration_ms ?? null) || $report->duration_ms < 0
            || ! \is_array($report->findings ?? null) || ! array_is_list($report->findings)
            || \count($expectedLines) !== \count($report->findings)) {
            return false;
        }

        $pending = array_fill_keys($expectedLines, true);
        foreach ($report->findings as $finding) {
            if (! self::matchesFinding($finding, $subject, $rule, $providerDigest)
                || ! isset($pending[$finding->line])) {
                return false;
            }
            unset($pending[$finding->line]);
        }

        return [] === $pending;
    }

    private static function matchesFinding(mixed $finding, string $subject, string $rule, string $providerDigest): bool
    {
        return $finding instanceof stdClass
            && '1.0' === ($finding->schema_version ?? null)
            && 'devkit-perf-audit' === ($finding->provider ?? null)
            && 'dev' === ($finding->provider_version ?? null)
            && $providerDigest === ($finding->provider_sha256 ?? null)
            && $subject === ($finding->subject ?? null)
            && $rule === ($finding->rule ?? null)
            && \is_int($finding->line ?? null) && $finding->line > 0
            && 1 === ($finding->occurrence ?? null);
    }
}
