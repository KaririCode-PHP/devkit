<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Holds the `assurance` entry of devkit.php: the profile a project runs by default and what it changes in each
 * profile.
 *
 * @internal
 */
final readonly class AssuranceSettings
{
    /** @param array<string, array<string, ControlChange>> $changes By profile, then by control */
    public function __construct(
        public AssuranceProfile $profile,
        private array $changes,
    ) {}

    /** Null when the project does not name the control in this profile. */
    public function change(AssuranceProfile $profile, AssuranceControl $control): ?ControlChange
    {
        return $this->changes[$profile->value][$control->value] ?? null;
    }
}
