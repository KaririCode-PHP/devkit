<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Says what `kcode init --lock` did to pin the installed tools in devkit.lock.
 *
 * @internal
 *
 * @since 1.16.1
 */
enum ToolsPin
{
    /** devkit.lock has the versions that are installed. */
    case Written;

    /** Composer left no lock in `.kcode/`, so there are no versions to pin. */
    case NothingInstalled;
}
