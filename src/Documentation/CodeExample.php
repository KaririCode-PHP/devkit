<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * An example of the documentation as code to run: its source, the line of the source its code starts at, the
 * code, and whether it runs; a sketch does not.
 *
 * @internal
 */
final readonly class CodeExample
{
    public function __construct(
        public string $path,
        public int $line,
        public string $code,
        public bool $runs,
    ) {}
}
