<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Security\ScannedSource;

/**
 * Holds one run of `kcode assure`, as its summary describes it.
 *
 * @internal
 */
final readonly class AssuranceRun
{
    /**
     * @param string|null         $project The name of the project; null when it has none a report can carry
     * @param ScannedSource       $source  Declared by the caller; the run does not establish it
     * @param list<ControlResult> $results One for each control of the plan, in its order
     */
    public function __construct(
        public ?string $project,
        public ScannedSource $source,
        public AssurancePlan $plan,
        public array $results,
        public AssuranceTools $tools,
    ) {}

    public function decision(): AssuranceDecision
    {
        return AssuranceDecision::of($this->plan->controls, $this->results);
    }
}
