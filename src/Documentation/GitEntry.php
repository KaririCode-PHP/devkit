<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a Git tree records for a path: the name of the object there, and its mode when that is one of a regular file.
 *
 * @internal
 */
final readonly class GitEntry
{
    public function __construct(
        public ?GitFileMode $mode,
        public ObjectName $name,
    ) {}
}
