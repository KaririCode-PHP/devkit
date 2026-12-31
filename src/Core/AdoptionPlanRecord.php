<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Writes the packet `kcode adoption:review plan` gives a participant, without what the scenario expects.
 *
 * @internal
 */
final readonly class AdoptionPlanRecord
{
    /** @return array<string, mixed> */
    public static function fields(AdoptionScenario $scenario): array
    {
        return [
            'version' => AdoptionScenario::VERSION,
            'scenario' => $scenario->id,
            'revision' => $scenario->revision->digits,
            'profile' => $scenario->profile->value,
            'entry' => $scenario->entry,
            'tasks' => $scenario->tasks,
        ];
    }
}
