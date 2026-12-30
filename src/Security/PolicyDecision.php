<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What the owner policy decides about the reports of a scan: it passes unless there is a reason against it.
 *
 * @internal
 */
final readonly class PolicyDecision
{
    public bool $passed;

    /** @var list<PolicyReason> Each reason once, in the byte order of its text */
    public array $reasons;

    /** @param list<PolicyReason> $reasons In any order, and possibly repeated */
    public function __construct(array $reasons)
    {
        $byText = [];
        foreach ($reasons as $reason) {
            $byText[$reason->text()] = $reason;
        }
        ksort($byText, SORT_STRING);
        $this->reasons = array_values($byText);
        $this->passed = [] === $reasons;
    }

    public function outcome(): PolicyOutcome
    {
        return match (true) {
            $this->passed => PolicyOutcome::Passed,
            $this->blockingFindingCount() === \count($this->reasons) => PolicyOutcome::Failed,
            default => PolicyOutcome::Incomplete,
        };
    }

    /** How many different findings block. */
    public function blockingFindingCount(): int
    {
        return \count(array_filter($this->reasons, static fn(PolicyReason $reason): bool => PolicyReasonKind::BlockingFinding === $reason->kind));
    }
}
