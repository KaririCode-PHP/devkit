<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Removes repeated findings and puts the rest in one canonical order: by file, line, rule and occurrence.
 *
 * @internal
 */
final readonly class PerformanceFindingSet
{
    /**
     * @param list<PerformanceFinding> $findings
     *
     * @return list<PerformanceFinding>
     */
    public static function normalize(array $findings): array
    {
        $unique = [];
        foreach ($findings as $finding) {
            $unique[\sprintf('%s:%010d:%s:%010d', $finding->subject, $finding->line, $finding->rule->value, $finding->occurrence)] = $finding;
        }
        ksort($unique, SORT_STRING);

        return array_values($unique);
    }
}
