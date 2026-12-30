<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a traceability link says that its origin does for its target.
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
