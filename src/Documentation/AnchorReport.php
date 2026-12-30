<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * How many links to a Markdown anchor were checked, how many could not be, and the anchors that do not exist.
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
