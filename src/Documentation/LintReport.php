<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What the Markdown lint read and found wrong.
 *
 * @internal
 */
final readonly class LintReport
{
    /** @param list<string> $issues */
    public function __construct(
        public int $checked,
        public array $issues,
    ) {}
}
