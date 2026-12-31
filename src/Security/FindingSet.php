<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The findings of a scan without exact duplicates, in a fixed order.
 *
 * @internal
 */
final readonly class FindingSet
{
    /**
     * Remove only identical canonical records; keep conflicting observations and providers.
     * @param list<SecurityFinding> $findings
     * @return list<SecurityFinding>
     */
    public static function normalize(array $findings): array
    {
        $unique = [];
        foreach ($findings as $finding) {
            $unique[SecurityFindingRecord::canonicalJson($finding)] = $finding;
        }
        ksort($unique, SORT_STRING);

        return array_values($unique);
    }
}
