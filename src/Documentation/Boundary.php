<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A forbidden direction between two namespaces, both in lower case.
 *
 * @internal
 */
final readonly class Boundary
{
    public function __construct(
        public string $from,
        public string $to,
    ) {}

    /** Whether the dependency leads from inside the first namespace into the second one. */
    public function forbids(Dependency $dependency): bool
    {
        return DependencyStatus::Internal === $dependency->status
            && str_starts_with(strtolower($dependency->from), $this->from . '\\')
            && str_starts_with(strtolower($dependency->to), $this->to . '\\');
    }
}
