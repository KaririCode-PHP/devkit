<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The documentation sources of a project in the order of their paths, and what the project lacks.
 *
 * @internal
 */
final readonly class Inventory
{
    /**
     * @param list<Source> $sources
     * @param list<string> $issues
     */
    public function __construct(
        public Package $package,
        public array $sources,
        public array $issues,
    ) {}
}
