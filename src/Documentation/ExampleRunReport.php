<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A run of the examples: the outcome of each one, the time each one had, why the run could not start, when it
 * could not, and the result that follows.
 *
 * @internal
 */
final readonly class ExampleRunReport
{
    public ExampleRunStatus $status;

    /** @param list<ExampleOutcome> $outcomes */
    public function __construct(
        public array $outcomes,
        public int $timeoutSeconds,
        public string $message = '',
    ) {
        $this->status = match (true) {
            '' !== $message, $this->count(ExampleStatus::Incomplete) > 0 => ExampleRunStatus::Incomplete,
            $this->failures() > 0 => ExampleRunStatus::Failed,
            default => ExampleRunStatus::Passed,
        };
    }

    /** How many examples ended with the status. */
    public function count(ExampleStatus $status): int
    {
        return \count(array_filter($this->outcomes, static fn(ExampleOutcome $outcome): bool => $status === $outcome->status));
    }

    /** How many examples were run and did not pass, whatever stopped them. */
    public function failures(): int
    {
        return \count($this->outcomes) - $this->count(ExampleStatus::Passed) - $this->count(ExampleStatus::Skipped);
    }
}
