<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The access to a property that a hook replaces.
 *
 * @internal
 */
enum HookKind: string
{
    case Get = 'get';
    case Set = 'set';
}
