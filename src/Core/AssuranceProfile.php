<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Names the selections of controls that `kcode assure` offers.
 *
 * @internal
 */
enum AssuranceProfile: string
{
    case Fast = 'fast';
    case Standard = 'standard';

    /** The controls each profile selects; the value says whether the control is required. */
    private const array CONTROLS = [
        self::Fast->value => [
            AssuranceControl::Style->value => true,
            AssuranceControl::StaticAnalysis->value => true,
        ],
        self::Standard->value => [
            AssuranceControl::Style->value => true,
            AssuranceControl::StaticAnalysis->value => true,
            AssuranceControl::Tests->value => true,
            AssuranceControl::Dependencies->value => true,
            AssuranceControl::SecurityScan->value => false,
        ],
    ];

    /** Whether the profile requires the control; null when it does not select it. */
    public function requirement(AssuranceControl $control): ?bool
    {
        return self::CONTROLS[$this->value][$control->value] ?? null;
    }
}
