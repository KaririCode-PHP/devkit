<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a project asks of `docs:quality` beyond the checks it always runs: a docblock coverage, examples that
 * are complete, and a clean Git provenance.
 *
 * @internal
 */
final readonly class QualityPolicy
{
    public function __construct(
        public ?CoverageMinimum $minimum,
        public bool $requireComplete,
        public bool $provenance,
    ) {}
}
