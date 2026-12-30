<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * How many specifications and contracts of a project have an implementation, a test, or both.
 *
 * @internal
 */
final readonly class TraceabilityCoverage
{
    public int $implemented;
    public int $verified;

    /** How many targets have both. */
    public int $linked;

    /** The share of the targets that have both, rounded to two places; null without a target. */
    public ?float $percentage;

    /**
     * @param list<TraceTarget> $targets
     * @param list<string> $issues
     */
    public function __construct(
        public array $targets,
        public array $issues,
    ) {
        $this->implemented = \count(array_filter($targets, static fn(TraceTarget $target): bool => $target->implemented));
        $this->verified = \count(array_filter($targets, static fn(TraceTarget $target): bool => $target->verified));
        $this->linked = \count(array_filter($targets, static fn(TraceTarget $target): bool => $target->isLinked()));
        $this->percentage = [] === $targets ? null : round(100.0 * (float) $this->linked / (float) \count($targets), 2);
    }
}
