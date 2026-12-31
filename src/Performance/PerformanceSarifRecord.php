<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Writes the blocking findings of a performance audit as a SARIF 2.1.0 log, with the summary and the remedy of every
 * rule.
 *
 * @internal
 */
final class PerformanceSarifRecord
{
    /** @return array<string, mixed> */
    public static function fields(AuditOutcome $outcome, string $toolVersion): array
    {
        return [
            '$schema' => 'https://json.schemastore.org/sarif-2.1.0.json',
            'version' => '2.1.0',
            'runs' => [[
                'tool' => ['driver' => [
                    'name' => 'kcode perf:audit',
                    'version' => $toolVersion,
                    'informationUri' => 'https://github.com/KaririCode-PHP/devkit',
                    'rules' => array_map(self::rule(...), PerformanceRule::cases()),
                ]],
                'results' => array_map(self::result(...), PerformanceFindingSet::normalize($outcome->evaluation->blocking)),
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private static function rule(PerformanceRule $rule): array
    {
        return [
            'id' => $rule->value,
            'shortDescription' => ['text' => $rule->summary()],
            'help' => ['text' => $rule->remedy()],
        ];
    }

    /** @return array<string, mixed> */
    private static function result(PerformanceFinding $finding): array
    {
        return [
            'ruleId' => $finding->rule->value,
            'level' => 'error',
            'message' => ['text' => $finding->rule->summary() . '. ' . $finding->rule->remedy()],
            'partialFingerprints' => ['kcodePerformanceFinding/v1' => $finding->fingerprint()->digits],
            'locations' => [['physicalLocation' => [
                'artifactLocation' => ['uri' => $finding->uri()],
                'region' => ['startLine' => $finding->line],
            ]]],
        ];
    }
}
