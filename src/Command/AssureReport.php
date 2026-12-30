<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\AssuranceDecision;
use KaririCode\Devkit\Core\AssurancePlan;
use KaririCode\Devkit\Core\CheckOutcome;
use KaririCode\Devkit\Core\ControlResult;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * How one call of `kcode assure` ended, and what it established before it did. It is what the console shows, not the
 * evidence of a run: that is assurance.json.
 *
 * @internal
 */
final readonly class AssureReport
{
    /**
     * @param AssurancePlan|null     $plan          Null when no plan was resolved
     * @param list<ControlResult>    $results       Empty unless a run completed
     * @param AssuranceDecision|null $decision      Of the run, or of the summary that verified
     * @param Sha256|null            $summarySha256 Of the summary a run recorded
     */
    public function __construct(
        public AssureMode $mode,
        public CheckOutcome $outcome,
        public ?AssurancePlan $plan = null,
        public array $results = [],
        public ?AssuranceDecision $decision = null,
        public ?Sha256 $summarySha256 = null,
    ) {}
}
