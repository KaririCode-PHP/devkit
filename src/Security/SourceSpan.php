<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Where the code a source finding is about starts and ends.
 *
 * @internal
 */
final readonly class SourceSpan
{
    public function __construct(
        public int $startLine,
        public int $startColumn,
        public int $endLine,
        public int $endColumn,
    ) {}

    /** The span as the occurrence of a finding states it: `line:column-line:column`. */
    public function text(): string
    {
        return \sprintf('%d:%d-%d:%d', $this->startLine, $this->startColumn, $this->endLine, $this->endColumn);
    }
}
