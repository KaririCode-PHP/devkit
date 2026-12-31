<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Encodes the boundary check as the last part of the document of `docs:architecture`.
 *
 * @internal
 */
final class BoundaryReportRecord
{
    /** @return array<string, mixed> */
    public static function fields(BoundaryReport $report): array
    {
        return [
            'rules' => array_map(self::rule(...), $report->rules),
            'violations' => array_map(static fn(BoundaryViolation $violation): array => ['rule' => self::rule($violation->rule), 'edge' => DependencyRecord::fields($violation->edge)], $report->violations),
        ];
    }

    /** @return array<string, string> */
    private static function rule(Boundary $boundary): array
    {
        return ['from' => $boundary->from, 'to' => $boundary->to];
    }
}
