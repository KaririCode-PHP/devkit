<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Names the developer an adoption exercise is for. Each one gets different tasks, not a different estimate of skill.
 *
 * @internal
 */
enum AdoptionProfile: string
{
    case Junior = 'junior';
    case Mid = 'mid';
    case Senior = 'senior';
}
