<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Gathers what the checks of a project against the specification found, and decides how they ended together.
 *
 * @internal
 */
final readonly class SpecificationReport
{
    /**
     * @param ComponentRepository|null  $expected The component the caller says the project is, when it does
     * @param list<SpecificationResult> $results  In the order of the checks
     */
    public function __construct(
        public Specification $specification,
        public ?ComponentRepository $expected,
        public array $results,
    ) {}

    /** A warning does not fail, and incomplete wins over failed. */
    public function outcome(): CheckOutcome
    {
        return match (true) {
            $this->count(SpecificationStatus::Incomplete) > 0 => CheckOutcome::Incomplete,
            $this->count(SpecificationStatus::Failed) > 0 => CheckOutcome::Failed,
            default => CheckOutcome::Passed,
        };
    }

    public function exitCode(): int
    {
        return $this->specification->exitStatus->of($this->outcome());
    }

    /** How many checks ended with that status. */
    public function count(SpecificationStatus $status): int
    {
        return \count(array_filter($this->results, static fn(SpecificationResult $result): bool => $status === $result->status));
    }
}
