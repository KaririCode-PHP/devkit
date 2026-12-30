<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What the origin of a traceability link does for its target, in the words of the manifest.
 *
 * @internal
 */
enum TraceRelation: string
{
    case Implements = 'implements';
    case Specifies = 'specifies';
    case Decides = 'decides';
    case Verifies = 'verifies';
    case Documents = 'documents';
    case Supports = 'supports';
}
