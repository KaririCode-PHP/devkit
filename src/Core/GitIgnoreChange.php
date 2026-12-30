<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Says what keeping `.kcode/` out of version control changed in the `.gitignore` of the project.
 *
 * @internal
 */
enum GitIgnoreChange: string
{
    /** No `.gitignore` existed; one was written with the entry. */
    case Created = 'created';

    /** The entry was added at the end of the file. */
    case Appended = 'appended';

    /** The `.kcode/build/` line of earlier releases was replaced by the entry. */
    case Migrated = 'migrated';

    /** A line already ignores the directory. */
    case Unchanged = 'unchanged';
}
