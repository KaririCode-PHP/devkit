<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Who decides that a control is part of a plan.
 *
 * @internal
 */
enum ControlOrigin: string
{
    /** The profile selects the control, and the project says nothing about it. */
    case Profile = 'profile';
    /** The configuration of the project names the control. */
    case Project = 'project';
}
