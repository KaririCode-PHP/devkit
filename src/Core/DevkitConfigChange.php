<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Says what became of an entry that a migration needs in devkit.php. The file is PHP that a person wrote, so kcode
 * changes it only where that is safe.
 *
 * @internal
 *
 * @since 1.16.1
 */
enum DevkitConfigChange
{
    /** The file has the entry, whether it was added now or was there already. */
    case InPlace;

    /** kcode did not add the entry, and the user has to write it. */
    case LeftToTheUser;
}
