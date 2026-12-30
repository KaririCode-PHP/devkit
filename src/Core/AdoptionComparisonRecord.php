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
            'version' => AdoptionScenario::VERSION,
            'scenario' => $scenario->id,
            'revision' => $scenario->revision->digits,
            'profile' => $scenario->profile->value,
            'comparison' => $comparison->verdict()->value,
            'mismatches' => array_column($comparison->mismatches, 'value'),
            'provenance' => 'submitted-not-attested',
            'qualitative_review' => 'not-evaluated',
        ];
    }
}
