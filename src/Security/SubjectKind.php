<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What a finding is about: a line of a project file, a package, or a control such as a request of an application.
 *
 * @internal
 */
enum SubjectKind: string
{
    case Source = 'source';
    case Package = 'package';
    case Control = 'control';
}
