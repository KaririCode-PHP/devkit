<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Says how one check of a project against the specification ended.
 *
 * @internal
 */
enum SpecificationStatus: string
{
    case Passed = 'passed';
    /** The specification recommends something else; the project still passes. */
    case Warning = 'warning';
    case Failed = 'failed';
    /** Something could not be read, which is never a pass. */
    case Incomplete = 'incomplete';
}
