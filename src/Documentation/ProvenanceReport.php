<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * How many sources were compared with the commit checked out, and those that differ from it.
 *
 * @internal
 */
final readonly class ProvenanceReport
{
    /** @param list<string> $issues */
    public function __construct(
        public GitHead $head,
        public int $checked,
        public array $issues,
    ) {}
}
