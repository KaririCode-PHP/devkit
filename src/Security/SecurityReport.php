<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Renders one scan for its readers: a summary for the console and a SARIF 2.1.0 log for other tools. Both are built
 * from normalized reports alone, so neither can carry a tool message, a matched text or a secret.
 *
 * @internal
 */
final readonly class SecurityReport
{
    /** Findings the summary lists before it points to the machine-readable reports. */
    private const int LISTED = 100;

    /**
     * @param array<string, string> $configured Pinned version of every configured provider, by provider id
     * @param array<string, string> $notes Fixed text for a provider that did not run or did not complete, by provider id
     */
    public static function summary(ScanResult $scan, SecurityPolicy $policy, array $configured, array $notes): string
    {
        // The last report of a provider counts.
        $reports = [];
        foreach ($scan->reports as $report) {
            $reports[$report->provider] = $report;
        }
        ksort($configured, SORT_STRING);
        $rows = [];
        $findings = [];
        foreach ($configured as $id => $version) {
            $report = $reports[$id] ?? null;
            $ranked = self::rank($report, $policy);
            $rows[] = self::row($id, $version, $report, self::blocking($ranked));
            array_push($findings, ...$ranked);
        }
        $blocking = self::blocking($findings);
        $lines = [
            \sprintf('Security scan of revision %s (%s)', $scan->source->revision->digits, $scan->source->dirty ? 'with uncommitted changes' : 'clean'),
            \sprintf('Policy: a finding of severity %s or higher blocks; a finding of unknown severity always blocks.', $policy->minimumBlockingSeverity->value),
            '',
            \sprintf('  %-26s %-12s %-12s %8s %8s', 'PROVIDER', 'VERSION', 'STATUS', 'FINDINGS', 'BLOCKING'),
            ...$rows,
            ...self::findings($findings, $blocking),
            ...self::notes($notes),
            '',
            self::verdict($scan->decision, $blocking),
            'Evidence SHA-256: ' . $scan->evidenceSha256->digits,
        ];

        return implode("\n", $lines) . "\n";
    }

    /**
     * The SARIF log of a scan, as the bytes of its file.
     * @param array<string, string> $artifacts Project-relative file that declares the packages a provider reports on, by provider id
     */
    public static function sarif(ScanResult $scan, array $artifacts): string
    {
        return json_encode(SarifRecord::fields($scan, $artifacts), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
    }

    /**
     * The findings of a provider that completed, each with what the policy says about it; none for any other.
     * @return list<RankedFinding>
     */
    private static function rank(?ProviderScanReport $report, SecurityPolicy $policy): array
    {
        return ScanStatus::Complete === $report?->status
            ? array_map(static fn(SecurityFinding $finding): RankedFinding => new RankedFinding($finding, $policy->blocks($finding->classification->severity)), $report->findings)
            : [];
    }

    /** @param list<RankedFinding> $findings */
    private static function blocking(array $findings): int
    {
        return \count(array_filter($findings, static fn(RankedFinding $ranked): bool => $ranked->blocking));
    }

    /** The table row of a configured provider; it counts findings only when the provider completed. */
    private static function row(string $id, string $version, ?ProviderScanReport $report, int $blocking): string
    {
        if (! $report instanceof ProviderScanReport || ScanStatus::Complete !== $report->status) {
            return \sprintf('  %-26s %-12s %-12s %8s %8s', $id, $version, $report instanceof ProviderScanReport ? $report->status->value : 'not run', '-', '-');
        }

        return \sprintf('  %-26s %-12s %-12s %8d %8d', $id, $version, $report->status->value, \count($report->findings), $blocking);
    }

    /**
     * The findings section: blocking findings first, at most LISTED of them, then where the rest are.
     * @param list<RankedFinding> $findings
     * @return list<string>
     */
    private static function findings(array $findings, int $blocking): array
    {
        if ([] === $findings) {
            return [];
        }
        usort($findings, self::compare(...));
        $lines = ['', \sprintf('Findings: %d, of which %d block', \count($findings), $blocking)];
        foreach (\array_slice($findings, 0, self::LISTED) as $ranked) {
            $lines[] = '  ' . ($ranked->blocking ? 'BLOCK  ' : 'allow  ') . $ranked->finding->description();
        }
        if (\count($findings) > self::LISTED) {
            $lines[] = \sprintf('  ... and %d more, listed in the JSON and SARIF reports.', \count($findings) - self::LISTED);
        }

        return $lines;
    }

    /** Blocking findings first, then by provider, place, rule and occurrence. */
    private static function compare(RankedFinding $left, RankedFinding $right): int
    {
        $key = static fn(RankedFinding $ranked): array => [
            $ranked->blocking ? 0 : 1, $ranked->finding->provider, $ranked->finding->subject, $ranked->finding->line, $ranked->finding->rule, $ranked->finding->occurrence,
        ];

        return $key($left) <=> $key($right);
    }

    /**
     * @param array<string, string> $notes
     * @return list<string>
     */
    private static function notes(array $notes): array
    {
        if ([] === $notes) {
            return [];
        }
        ksort($notes, SORT_STRING);
        $lines = ['', 'Notes:'];
        foreach ($notes as $id => $note) {
            $lines[] = \sprintf('  %s: %s', $id, $note);
        }

        return $lines;
    }

    private static function verdict(PolicyDecision $decision, int $blocking): string
    {
        return match ($decision->outcome()) {
            PolicyOutcome::Passed => 'Result: passed. Every required provider completed and no finding blocks.',
            PolicyOutcome::Failed => \sprintf('Result: failed. %d finding(s) block.', $blocking),
            PolicyOutcome::Incomplete => \sprintf(
                'Result: incomplete. %d required or selected control(s) did not complete; %d finding(s) block.',
                \count($decision->reasons) - $decision->blockingFindingCount(),
                $blocking,
            ),
        };
    }
}
