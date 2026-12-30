<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * What the configuration of a project says about one control of a profile.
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
