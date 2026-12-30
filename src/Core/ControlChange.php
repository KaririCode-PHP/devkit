<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Says what the configuration of a project changes about one control of an assurance profile.
 *
 * @internal
 */
final readonly class ControlChange
{
    /**
     * @param bool         $selected  Whether the control runs
     * @param bool|null    $required  Null when the profile decides
     * @param list<string> $arguments Added to the command of the control
     */
    public function __construct(
        public bool $selected = true,
        public ?bool $required = null,
        public array $arguments = [],
    ) {}
}
