<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Records one lane of a baseline: the instructions of a steady pass and, when the benchmark has a reference, their
 * ratio to the reference's.
 *
 * @internal
 */
final readonly class BaselineLane
{
    public function __construct(
        public int $instructions,
        public ?float $ratio = null,
    ) {}
}
