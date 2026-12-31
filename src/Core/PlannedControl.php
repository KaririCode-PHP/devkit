<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Holds one control of a plan: the command it runs and whether the run needs its result.
 *
 * @internal
 */
final readonly class PlannedControl
{
    /** @param list<string> $command The kcode command, with the arguments the project adds */
    public function __construct(
        public AssuranceControl $control,
        public array $command,
        public bool $required,
        public ControlOrigin $origin,
    ) {}
}
