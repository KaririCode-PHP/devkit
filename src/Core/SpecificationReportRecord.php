<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Writes the JSON document of `kcode spec:check`.
 *
 * @internal
 */
final readonly class SpecificationReportRecord
{
    /** @return array<string, mixed> */
    public static function fields(SpecificationReport $report): array
    {
        $specification = $report->specification;

        return [
            'schema_version' => '1.0',
            'command' => 'spec:check',
            'specification' => [
                'repository' => $specification->repository,
                'revision' => $specification->revision,
                'version' => $specification->version,
                'status' => $specification->status,
                'arfa' => $specification->arfaVersion,
            ],
            ...(null === $report->expectedRepository ? [] : ['expected_repository' => $report->expectedRepository]),
            'status' => $report->outcome()->value,
            'exit_code' => $report->exitCode(),
            'checks' => array_map(self::result(...), $report->results),
        ];
    }

    /** @return array<string, mixed> */
    private static function result(SpecificationResult $result): array
    {
        return ['check' => $result->check, 'status' => $result->status->value, 'message' => $result->message];
    }
}
