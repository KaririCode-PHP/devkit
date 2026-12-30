<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * How many references lead from one namespace or component to another.
 *
 * @internal
 */
final readonly class ReferenceCount
{
    public function __construct(
        public string $from,
        public string $to,
        public int $references,
    ) {}
}
