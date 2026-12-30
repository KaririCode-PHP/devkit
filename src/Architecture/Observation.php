<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Records what one verifier observed about one requirement. Its form says nothing about who produced it.
 *
 * @internal
 */
final readonly class Observation
{
    /** @param list<ObservedArtifact> $artifacts */
    public function __construct(
        public ObservationContext $context,
        public ObservationState $state,
        public array $artifacts,
    ) {}
}
