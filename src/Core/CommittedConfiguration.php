<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Hands `kcode spec:check` the configuration of one tool that a project commits at its root, as text.
 *
 * @internal
 */
final readonly class CommittedConfiguration
{
    /** @param string $name The name of the file at the root of the project */
    public function __construct(
        public string $tool,
        public string $name,
        public string $contents,
    ) {}
}
