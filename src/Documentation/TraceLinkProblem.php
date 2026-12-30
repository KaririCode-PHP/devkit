<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Why a record of the traceability manifest is no link, in the words of the issue that says so.
 *
 * @internal
 */
enum TraceLinkProblem: string
{
    case InvalidRelation = 'invalid relation.';
    case UnresolvedEndpoint = 'unresolved or ambiguous endpoint.';
    case IdenticalEndpoints = 'identical endpoints.';
    case Duplicate = 'duplicate link.';
}
