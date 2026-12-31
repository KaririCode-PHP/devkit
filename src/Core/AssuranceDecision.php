<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Decides what the results of a run lead to: it passed unless a control gives a reason against it.
 *
 * @internal
 */
final readonly class AssuranceDecision
{
    /** @param list<DecisionReason> $reasons In the order of the plan */
    public function __construct(public array $reasons) {}

    /**
     * @param list<PlannedControl> $controls
     * @param list<ControlResult>  $results
     */
    public static function of(array $controls, array $results): self
    {
        $statuses = [];
        foreach ($results as $result) {
            $statuses[$result->control->value] = $result->reason->status();
        }
        $reasons = [];
        foreach ($controls as $planned) {
            $kind = match ($statuses[$planned->control->value] ?? null) {
                AssuranceStatus::Passed => null,
                AssuranceStatus::Failed => DecisionReasonKind::ControlFailed,
                // An optional control may be unavailable; when it runs, its result counts like any other.
                AssuranceStatus::Unavailable => $planned->required ? DecisionReasonKind::RequiredControlUnavailable : null,
                AssuranceStatus::Error => DecisionReasonKind::ControlError,
                null => DecisionReasonKind::ControlNotRun,
            };
            if ($kind instanceof DecisionReasonKind) {
                $reasons[] = new DecisionReason($kind, $planned->control);
            }
        }

        return new self($reasons);
    }

    /** Failed: every control completed and at least one reported findings. Incomplete: any other reason, whatever else was found. */
    public function outcome(): CheckOutcome
    {
        return match (true) {
            [] === $this->reasons => CheckOutcome::Passed,
            $this->failedControlCount() === \count($this->reasons) => CheckOutcome::Failed,
            default => CheckOutcome::Incomplete,
        };
    }

    /** How many controls reported findings. */
    public function failedControlCount(): int
    {
        return \count(array_filter($this->reasons, static fn(DecisionReason $reason): bool => DecisionReasonKind::ControlFailed === $reason->kind));
    }
}
