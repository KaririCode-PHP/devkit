<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\ValueObject\GitRevision;

/**
 * A blind adoption exercise on one revision of a project, with the tasks of one profile.
 *
 * @internal
 */
final readonly class AdoptionScenario
{
    /** The version of every document of an exercise: the scenario, the packet, the evidence and the comparison. */
    public const int VERSION = 1;

    /** @param non-empty-list<string> $tasks */
    public function __construct(
        public string $id,
        public GitRevision $revision,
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
