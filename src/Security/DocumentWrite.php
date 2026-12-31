<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Says whether a report reached its file, so that a command does not end as if it had when it did not.
 *
 * @internal
 *
 * @since 1.16.1
 */
enum DocumentWrite
{
    /** The file holds the whole report. */
    case Done;

    /** The file is what it was before. */
    case Failed;
}
