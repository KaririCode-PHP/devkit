<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Projects a finished scan into a SARIF 2.1.0 log: one run per provider report, including the reports that did not
 * complete. Built from normalized reports alone, it cannot carry a tool message, a matched text or a secret.
 *
 * @internal
 */
final class SarifRecord
{
    /**
     * @param array<string, string> $artifacts Project-relative file that declares the packages a provider reports on, by provider id
     * @return array<string, mixed>
     */
    public static function fields(ScanResult $scan, array $artifacts): array
    {
        return [
            '$schema' => 'https://json.schemastore.org/sarif-2.1.0.json',
            'version' => '2.1.0',
            'runs' => array_map(static fn(ProviderScanReport $report): array => self::run($report, $scan, $artifacts[$report->provider] ?? null), $scan->reports),
        ];
    }

    /** @return array<string, mixed> */
    private static function run(ProviderScanReport $report, ScanResult $scan, ?string $artifact): array
    {
        $rules = array_values(array_unique(array_map(static fn(SecurityFinding $finding): string => $finding->rule, $report->findings)));
        sort($rules, SORT_STRING);
        $places = array_flip($rules);

        return [
            'tool' => ['driver' => [
                'name' => $report->provider, 'version' => $report->version->text,
                'rules' => array_map(static fn(string $rule): array => ['id' => $rule], $rules),
            ]],
            'invocations' => [self::invocation($report)],
            'results' => array_map(static fn(SecurityFinding $finding): array => self::result($finding, $places, $artifact), $report->findings),
            'properties' => [
                'status' => $report->status->value, 'providerSha256' => $report->sha256->digits, 'revision' => $scan->source->revision->digits,
                'sourceSha256' => $scan->source->sha256->digits, 'dirty' => $scan->source->dirty, 'evidenceSha256' => $scan->evidenceSha256->digits,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function invocation(ProviderScanReport $report): array
    {
        return ScanStatus::Complete === $report->status ? ['executionSuccessful' => true] : [
            'executionSuccessful' => false,
            'toolExecutionNotifications' => [[
                'level' => 'error',
                'message' => ['text' => \sprintf('The %s scan did not complete (%s); it reports no result.', $report->provider, $report->status->value)],
            ]],
        ];
    }

    /**
     * @param array<array-key, int> $places The place of each rule of the run in its driver
     * @return array<string, mixed>
     */
    private static function result(SecurityFinding $finding, array $places, ?string $artifact): array
    {
        $classification = $finding->classification;
        $properties = [
            'category' => $finding->category->value, 'severity' => $classification->severity->value, 'confidence' => $classification->confidence->value,
            'cwe' => $classification->cwe?->id, 'cve' => $classification->cve?->id, 'cvssTenths' => $classification->cvss?->tenths, 'cvssVector' => $classification->cvss?->vector,
        ];

        return [
            'ruleId' => $finding->rule,
            'ruleIndex' => $places[$finding->rule],
            'level' => self::level($classification->severity),
            'message' => ['text' => $finding->description() . '.'],
            'locations' => [self::location($finding, $artifact)],
            'partialFingerprints' => ['kcodeFinding/v1' => $finding->fingerprint()->digits],
            // What the provider does not say is left out, not reported as null.
            'properties' => array_filter($properties, static fn(string|int|null $value): bool => null !== $value),
        ];
    }

    /** An unknown severity always blocks, so it is reported as an error. */
    private static function level(Severity $severity): string
    {
        return match ($severity) {
            Severity::Unknown, Severity::Critical, Severity::High => 'error',
            Severity::Medium => 'warning',
            Severity::Low, Severity::Info => 'note',
        };
    }

    /** @return array<string, mixed> */
    private static function location(SecurityFinding $finding, ?string $artifact): array
    {
        if (SubjectKind::Source === $finding->subjectKind) {
            return ['physicalLocation' => ['artifactLocation' => ['uri' => $finding->subject, 'uriBaseId' => '%SRCROOT%'], 'region' => ['startLine' => $finding->line]]];
        }

        return (null === $artifact ? [] : ['physicalLocation' => ['artifactLocation' => ['uri' => $artifact, 'uriBaseId' => '%SRCROOT%']]])
            + ['logicalLocations' => [['name' => $finding->subject, 'kind' => $finding->subjectKind->value]]];
    }
}
