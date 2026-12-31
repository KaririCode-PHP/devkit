<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Names the rule of an assurance decision that a control does not meet. The value starts the reason a summary records.
 *
 * @internal
 */
enum DecisionReasonKind: string
{
    case ControlFailed = 'control_failed';
    case RequiredControlUnavailable = 'required_control_unavailable';
    case ControlError = 'control_error';
    /** The control is planned and has no result. */
    case ControlNotRun = 'control_not_run';
}
