<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a traceability link can name at either end: a file by its path, or a declaration by its name.
 *
 * @internal
 */
enum EndpointKind: string
{
    case File = 'file';
    case Symbol = 'symbol';
}
