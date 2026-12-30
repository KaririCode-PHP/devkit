<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Writes the report of `kcode adoption:review check`, which says that it neither attests nor grades the exercise.
 *
 * @internal
 */
final readonly class AdoptionComparisonRecord
{
    /** @return array<string, mixed> */
    public static function fields(AdoptionComparison $comparison): array
    {
        $scenario = $comparison->scenario;

        return [
            'version' => 1,
            'scenario' => $scenario->id,
            'revision' => $scenario->revision,
            'profile' => $scenario->profile->value,
            'comparison' => $comparison->matches() ? 'match' : 'mismatch',
            'mismatches' => $comparison->mismatches,
            'provenance' => 'submitted-not-attested',
            'qualitative_review' => 'not-evaluated',
        ];
    }
}
