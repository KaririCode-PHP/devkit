<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The result of `docs:references`: how many links to a heading were checked, how many could not be, and those whose
 * heading does not exist.
 *
 * @internal
 */
final readonly class AnchorReport
{
    /** @param list<string> $issues */
    public function __construct(
        public int $checked,
        public int $skipped,
        public array $issues,
    ) {}
}
