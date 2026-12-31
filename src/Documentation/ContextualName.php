<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A type name that names no type by itself: what it means depends on the declaration that writes it.
 *
 * @internal
 */
enum ContextualName: string
{
    case Self = 'self';
    case Parent = 'parent';
    case Static = 'static';
}
