<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Projects immutable performance evidence into the versioned JSON and SARIF interchange documents.
 *
 * @internal
 */
final class PerformanceReport
{
    /** @return array<string, mixed> */
    public static function jsonDocument(PerformanceEvidence $evidence): array
    {
        $findings = PerformanceFindingSet::normalize($evidence->findings);
        $body = [
            'schema_version' => '1.0',
            'command' => $evidence->command,
            'revision' => $evidence->revision,
            'php_version' => \PHP_VERSION,
            'status' => $evidence->status,
            'exit_code' => $evidence->exitCode(),
            'findings_count' => \count($findings),
            'findings' => array_map(self::findingRecord(...), $findings),
            'metrics' => $evidence->metrics,
        ];
        $body['evidence_sha256'] = hash('sha256', json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return $body;
    }

    /**
     * The findings as SARIF 2.1.0, with the summary and the remedy of each rule.
     *
     * @return array<string, mixed>
     */
    public static function sarifDocument(PerformanceEvidence $evidence, string $toolVersion): array
    {
        $rules = array_map(static fn(PerformanceRule $rule): array => [
            'id' => $rule->value,
            'shortDescription' => ['text' => $rule->summary()],
            'help' => ['text' => $rule->remedy()],
        ], PerformanceRule::cases());

        $results = array_map(static fn(PerformanceFinding $finding): array => [
            'ruleId' => $finding->rule->value,
            'level' => 'error',
            'message' => ['text' => $finding->rule->summary() . '. ' . $finding->rule->remedy()],
            'partialFingerprints' => ['kcodePerformanceFinding/v1' => $finding->fingerprint()],
            'locations' => [['physicalLocation' => [
                'artifactLocation' => ['uri' => $finding->uri()],
                'region' => ['startLine' => $finding->line],
            ]]],
        ], PerformanceFindingSet::normalize($evidence->findings));

        return [
            '$schema' => 'https://json.schemastore.org/sarif-2.1.0.json',
            'version' => '2.1.0',
            'runs' => [[
                'tool' => ['driver' => ['name' => 'kcode perf:audit', 'version' => $toolVersion, 'informationUri' => 'https://github.com/KaririCode-PHP/devkit', 'rules' => $rules]],
                'results' => $results,
            ]],
        ];
    }

    /** @return array{schema_version: string, provider: string, provider_version: string, provider_sha256: string, rule: string, subject: string, line: int, occurrence: int} */
    public static function findingRecord(PerformanceFinding $finding): array
    {
        return [
            'schema_version' => '1.0',
            'provider' => 'devkit-perf-audit',
            'provider_version' => $finding->providerVersion,
            'provider_sha256' => $finding->providerSha256,
            'rule' => $finding->rule->value,
            'subject' => $finding->subject,
            'line' => $finding->line,
            'occurrence' => $finding->occurrence,
        ];
    }
}
