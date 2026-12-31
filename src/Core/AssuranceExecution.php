<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Says where the tools of an assurance run were started.
 *
 * @internal
 */
enum AssuranceExecution: string
{
    case Host = 'host';
    /** In the DevKit container, except the controls that always run on the host. */
    case Docker = 'docker';
}
