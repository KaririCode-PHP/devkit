<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\InvalidAssurancePlanException;

/**
 * Holds the effective plan of `kcode assure`: the controls a profile selects and what the project changes in it.
 * Nothing here runs a control.
 *
 * @internal
 */
final readonly class AssurancePlan
{
    /**
     * @param list<PlannedControl>   $controls In the order of the run
     * @param list<AssuranceControl> $disabled Controls of the profile that the project configuration removes
     */
    public function __construct(
        public AssuranceProfile $profile,
        public array $controls,
        public array $disabled,
    ) {}

    /**
     * @param array<array-key, mixed> $settings The `assurance` entry of devkit.php
     * @param string|null $profile The profile the caller asks for; the project default applies without one
     * @throws InvalidAssurancePlanException With fixed text that names the entry that is not accepted
     */
    public static function resolve(array $settings, ?string $profile = null): self
    {
        $configured = AssuranceSettingsReader::read($settings);
        $selected = null === $profile ? $configured->profile : AssuranceProfile::tryFrom($profile) ?? throw InvalidAssurancePlanException::unknownProfile();
        $controls = [];
        $disabled = [];
        foreach (AssuranceControl::cases() as $control) {
            $requirement = $selected->requirement($control);
            $change = $configured->change($selected, $control);
            if ($change instanceof ControlChange ? $change->selected : null !== $requirement) {
                $controls[] = self::planned($control, $requirement, $change);
            } elseif (null !== $requirement) {
                $disabled[] = $control;
            }
        }

        return new self($selected, $controls, $disabled);
    }

    private static function planned(AssuranceControl $control, ?bool $requirement, ?ControlChange $change): PlannedControl
    {
        if (! $change instanceof ControlChange) {
            return new PlannedControl($control, $control->command(), true === $requirement, ControlOrigin::Profile);
        }

        // A control the project adds is required unless the project says otherwise.
        return new PlannedControl($control, [...$control->command(), ...$change->arguments], $change->required ?? $requirement ?? true, ControlOrigin::Project);
    }
}
