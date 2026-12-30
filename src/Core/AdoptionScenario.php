<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * A blind adoption exercise on one revision of a project, with the tasks of one profile.
 *
 * @internal
 */
final readonly class AdoptionScenario
{
    /** @param non-empty-list<string> $tasks */
    public function __construct(
        public string $id,
        public string $revision,
        public string $entry,
        public AdoptionProfile $profile,
        public array $tasks,
        public AdoptionRun $expected,
    ) {}

    /** Compares the recorded run, not the competence of a person or the correctness of free-form answers. */
    public function compare(AdoptionRun $recorded): AdoptionComparison
    {
        return new AdoptionComparison($this, $this->expected->differences($recorded));
    }
}
