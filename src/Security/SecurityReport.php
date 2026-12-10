<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Readable summary and SARIF 2.1.0 rendering of one scan.
 * Both are built from normalized reports alone, so neither can carry a tool message, a matched text or a secret.
 */
final readonly class SecurityReport
{
    /** SARIF level per severity; an unknown severity always blocks, so it is reported as an error. */
    private const array LEVEL = ['unknown' => 'error', 'critical' => 'error', 'high' => 'error', 'medium' => 'warning', 'low' => 'note', 'info' => 'note'];

    /** Findings the summary lists before it points to the machine-readable reports. */
    private const int LISTED = 100;

    /**
     * What a policy decision means for the caller: `passed`, `failed` (every selected control completed and
     * findings block) or `incomplete` (a control is missing or did not complete, whatever else was found).
     * @param array{passed: bool, reasons: list<string>} $decision
     */
    public static function outcome(array $decision): string
    {
        if ($decision['passed']) {
            return 'passed';
        }
        foreach ($decision['reasons'] as $reason) {
            if (! str_starts_with($reason, 'blocking_finding:')) {
                return 'incomplete';
            }
        }

        return 'failed';
    }

    /**
     * @param list<ProviderScanReport> $reports
     * @param array{passed: bool, reasons: list<string>} $decision
     * @param array<string, string> $configured Pinned version of every configured provider, by provider id
     * @param array<string, string> $notes Fixed text for a provider that did not run or did not complete, by provider id
     */
    public static function summary(array $reports, array $decision, SecurityPolicy $policy, array $configured, array $notes, string $revision, bool $dirty, string $digest): string
    {
        $lines = [
            \sprintf('Security scan of revision %s (%s)', $revision, $dirty ? 'with uncommitted changes' : 'clean'),
            \sprintf('Policy: a finding of severity %s or higher blocks; a finding of unknown severity always blocks.', $policy->minimumBlockingSeverity),
            '',
            \sprintf('  %-26s %-12s %-12s %8s %8s', 'PROVIDER', 'VERSION', 'STATUS', 'FINDINGS', 'BLOCKING'),
        ];
        $byProvider = [];
        foreach ($reports as $report) {
            $byProvider[$report->provider] = $report;
        }
        ksort($configured, SORT_STRING);
        $findings = [];
        $blocking = 0;
        foreach ($configured as $id => $version) {
            $report = $byProvider[$id] ?? null;
            if (null === $report || ScanStatus::Complete !== $report->status) {
                $lines[] = \sprintf('  %-26s %-12s %-12s %8s %8s', $id, $version, null === $report ? 'not run' : $report->status->value, '-', '-');

                continue;
            }
            $blocked = 0;
            foreach ($report->findings as $finding) {
                $record = $finding->toArray();
                $blocks = $policy->blocks((string) $record['severity']);
                $blocked += $blocks ? 1 : 0;
                $findings[] = [$blocks ? 0 : 1, $record];
            }
            $blocking += $blocked;
            $lines[] = \sprintf('  %-26s %-12s %-12s %8d %8d', $id, $version, 'complete', \count($report->findings), $blocked);
        }
        if ([] !== $findings) {
            usort($findings, static fn (array $a, array $b): int => [$a[0], $a[1]['provider'], $a[1]['subject'], $a[1]['line'], $a[1]['rule'], $a[1]['occurrence']]
                <=> [$b[0], $b[1]['provider'], $b[1]['subject'], $b[1]['line'], $b[1]['rule'], $b[1]['occurrence']]);
            $lines[] = '';
            $lines[] = \sprintf('Findings: %d, of which %d block', \count($findings), $blocking);
            foreach (\array_slice($findings, 0, self::LISTED) as [$order, $record]) {
                $lines[] = '  ' . (0 === $order ? 'BLOCK  ' : 'allow  ') . self::describe($record);
            }
            if (\count($findings) > self::LISTED) {
                $lines[] = \sprintf('  ... and %d more, listed in the JSON and SARIF reports.', \count($findings) - self::LISTED);
            }
        }
        ksort($notes, SORT_STRING);
        if ([] !== $notes) {
            $lines[] = '';
            $lines[] = 'Notes:';
            foreach ($notes as $id => $note) {
                $lines[] = \sprintf('  %s: %s', $id, $note);
            }
        }
        $incomplete = \count(array_filter($decision['reasons'], static fn (string $reason): bool => ! str_starts_with($reason, 'blocking_finding:')));
        $lines[] = '';
        $lines[] = match (self::outcome($decision)) {
            'passed' => 'Result: passed. Every required provider completed and no finding blocks.',
            'failed' => \sprintf('Result: failed. %d finding(s) block.', $blocking),
            default => \sprintf('Result: incomplete. %d required or selected control(s) did not complete; %d finding(s) block.', $incomplete, $blocking),
        };
        $lines[] = 'Evidence SHA-256: ' . $digest;

        return implode("\n", $lines) . "\n";
    }

    /**
     * One SARIF run per provider report, including the reports that did not complete.
     * @param list<ProviderScanReport> $reports
     * @param array<string, string> $artifacts Project-relative file that declares the packages a provider reports on, by provider id
     */
    public static function sarif(array $reports, array $artifacts, string $revision, string $sourceDigest, bool $dirty, string $digest): string
    {
        $runs = [];
        foreach ($reports as $report) {
            $rules = [];
            foreach ($report->findings as $finding) {
                $rules[] = (string) $finding->toArray()['rule'];
            }
            $rules = array_values(array_unique($rules));
            sort($rules, SORT_STRING);
            $results = [];
            foreach ($report->findings as $finding) {
                $results[] = self::result($finding, $rules, $artifacts[$report->provider] ?? null);
            }
            $complete = ScanStatus::Complete === $report->status;
            $invocation = ['executionSuccessful' => $complete];
            if (! $complete) {
                $invocation['toolExecutionNotifications'] = [[
                    'level' => 'error',
                    'message' => ['text' => \sprintf('The %s scan did not complete (%s); it reports no result.', $report->provider, $report->status->value)],
                ]];
            }
            $runs[] = [
                'tool' => ['driver' => [
                    'name' => $report->provider, 'version' => $report->version,
                    'rules' => array_map(static fn (string $rule): array => ['id' => $rule], $rules),
                ]],
                'invocations' => [$invocation],
                'results' => $results,
                'properties' => [
                    'status' => $report->status->value, 'providerSha256' => $report->sha256, 'revision' => $revision,
                    'sourceSha256' => $sourceDigest, 'dirty' => $dirty, 'evidenceSha256' => $digest,
                ],
            ];
        }

        return json_encode(
            ['$schema' => 'https://json.schemastore.org/sarif-2.1.0.json', 'version' => '2.1.0', 'runs' => $runs],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT,
        ) . "\n";
    }

    /**
     * @param list<string> $rules Rule ids of the run, in the order of its driver
     * @return array<string, mixed>
     */
    private static function result(SecurityFinding $finding, array $rules, ?string $artifact): array
    {
        $record = $finding->toArray();
        $location = [];
        if ('source' === $record['subject_kind']) {
            $location['physicalLocation'] = [
                'artifactLocation' => ['uri' => $record['subject'], 'uriBaseId' => '%SRCROOT%'],
                'region' => ['startLine' => $record['line']],
            ];
        } else {
            if (null !== $artifact) {
                $location['physicalLocation'] = ['artifactLocation' => ['uri' => $artifact, 'uriBaseId' => '%SRCROOT%']];
            }
            $location['logicalLocations'] = [['name' => $record['subject'], 'kind' => $record['subject_kind']]];
        }
        $properties = ['category' => $record['category'], 'severity' => $record['severity'], 'confidence' => $record['confidence']];
        foreach (['cwe' => 'cwe', 'cve' => 'cve', 'cvss_tenths' => 'cvssTenths', 'cvss_vector' => 'cvssVector'] as $field => $name) {
            if (null !== $record[$field]) {
                $properties[$name] = $record[$field];
            }
        }

        return [
            'ruleId' => $record['rule'],
            'ruleIndex' => (int) array_search($record['rule'], $rules, true),
            'level' => self::LEVEL[(string) $record['severity']] ?? 'error',
            'message' => ['text' => self::describe($record) . '.'],
            'locations' => [$location],
            'partialFingerprints' => ['kcodeFinding/v1' => $finding->fingerprint()],
            'properties' => $properties,
        ];
    }

    /**
     * One line built from normalized fields only.
     * @param array<string, string|int|null> $record
     */
    private static function describe(array $record): string
    {
        $where = 'source' === $record['subject_kind']
            ? \sprintf('%s:%d', (string) $record['subject'], (int) $record['line'])
            : \sprintf('%s %s', (string) $record['subject_kind'], (string) $record['subject']);
        $facts = 'severity ' . ($record['severity'] ?? '');
        foreach (['cwe', 'cve'] as $field) {
            $value = $record[$field];
            $facts .= null === $value ? '' : ', ' . $value;
        }

        return \sprintf('%s: %s in %s (%s)', (string) $record['provider'], (string) $record['rule'], $where, $facts);
    }
}
