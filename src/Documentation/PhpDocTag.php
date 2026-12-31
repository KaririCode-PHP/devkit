<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A tag that starts a line of a docblock: its name in lower case, and the rest of the line.
 *
 * @internal
 */
final readonly class PhpDocTag
{
    public function __construct(
        public string $name,
        public string $value,
    ) {}
}
