<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\Endpoint;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Documentation\SymbolKind;
use KaririCode\Devkit\Documentation\Traceability;
use KaririCode\Devkit\Documentation\TraceabilityCoverage;
use KaririCode\Devkit\Documentation\TraceLink;
use KaririCode\Devkit\Documentation\TraceRelation;
use KaririCode\Devkit\Documentation\TraceTarget;

/**
 * Measures how many specifications and interfaces of a project are linked to an implementation and to a test. It counts
 * declared links; whether the code does what a specification says is not judged.
 *
 * @internal
 */
final class DocumentationTraceabilityCoverage
{
    /** The issues of the links come first, then those of the coverage, which only the strict mode has. */
    public function build(Traceability $traceability, bool $strict = false): TraceabilityCoverage
    {
        $specifications = array_values(array_filter($traceability->sources, static fn(Endpoint $source): bool => SourceRole::Specification === $source->role));
        $targets = array_map(
            fn(Endpoint $endpoint): TraceTarget => new TraceTarget($endpoint, $this->implemented($endpoint, $traceability->links), $this->verified($endpoint, $traceability->links)),
            [...$specifications, ...$traceability->contracts],
        );

        return new TraceabilityCoverage($targets, [...$traceability->issues, ...($strict ? $this->issues($targets) : [])]);
    }

    /**
     * Whether an implementation file or a class is linked as implementing the target.
     *
     * @param list<TraceLink> $links
     */
    private function implemented(Endpoint $target, array $links): bool
    {
        return array_any($links, static fn(TraceLink $link): bool => $link->to->equals($target) && TraceRelation::Implements === $link->relation && \in_array($link->from->role, [SourceRole::Implementation, SymbolKind::Class_], true));
    }

    /**
     * Whether a test is linked as verifying the target.
     *
     * @param list<TraceLink> $links
     */
    private function verified(Endpoint $target, array $links): bool
    {
        return array_any($links, static fn(TraceLink $link): bool => $link->to->equals($target) && TraceRelation::Verifies === $link->relation && SourceRole::Test === $link->from->role);
    }

    /**
     * An issue for each target that is not both implemented and verified, or for an
     * empty scope.
     *
     * @param list<TraceTarget> $targets
     * @return list<string>
     */
    private function issues(array $targets): array
    {
        if ([] === $targets) {
            return ['No specification or contract targets in scope.'];
        }
        $issues = [];
        foreach ($targets as $target) {
            if (! $target->isLinked()) {
                $issues[] = 'Missing explicit implementation or verification link: ' . $target->endpoint->id;
            }
        }

        return $issues;
    }
}
