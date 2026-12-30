<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The result of `docs:lint`: how many Markdown documents were read, and what is wrong in them.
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
