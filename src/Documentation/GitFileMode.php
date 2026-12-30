<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The modes that a Git tree gives a regular file; a symbolic link, a submodule and a directory have others.
 *
 * @internal
 */
enum GitFileMode: string
{
    case Plain = '100644';
    case Executable = '100755';
}
