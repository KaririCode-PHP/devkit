<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Says who decides that a control is part of an assurance plan: its profile, or the project.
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
