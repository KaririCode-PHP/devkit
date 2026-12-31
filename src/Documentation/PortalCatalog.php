<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The components of a portal and the routes of their pages.
 *
 * @internal
 */
final readonly class PortalCatalog
{
    /** Whether every export was admitted, there was one, and no route is given twice. */
    public bool $passed;

    /**
     * @param list<PortalComponent> $components In the order of their packages
     * @param list<PortalRoute> $routes In the order of their paths
     * @param list<string> $issues
     */
    public function __construct(
        public bool $publicationRequired,
        public array $components,
        public array $routes,
        public array $issues,
    ) {
        $this->passed = [] === $issues && [] !== $components;
    }
}
