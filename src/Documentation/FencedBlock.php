<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A closed fenced code block: the info string of its opening fence, and the lines of its body with the
 * numbers of the first and of the last one (1-based; an empty body ends on the line before it starts).
 *
 * @internal
 */
final readonly class FencedBlock
{
    /** @param list<string> $body */
    public function __construct(
        public string $info,
        public int $start,
        public int $end,
        public array $body,
    ) {}
}
