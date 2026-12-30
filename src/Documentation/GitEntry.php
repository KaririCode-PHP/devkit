<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a Git tree records for a path: the file mode and the name of the object.
 *
 * @internal
 */
final readonly class GitEntry
{
    public function __construct(
        public string $mode,
        public string $oid,
    ) {}

    /** Whether the entry is a regular file, executable or not; a symbolic link and a submodule are none. */
    public function isFile(): bool
    {
        return \in_array($this->mode, ['100644', '100755'], true);
    }
}
