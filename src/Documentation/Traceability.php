<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The links that the traceability manifest of a project declares and that hold, and the sources and contracts
 * they can name. Without a manifest there is no digest and no link.
 *
 * @internal
 */
final readonly class Traceability
{
    /**
     * @param list<Endpoint> $sources
     * @param list<Endpoint> $contracts
     * @param list<TraceLink> $links
     * @param list<string> $issues
     */
    public function __construct(
        public ?string $manifestSha256,
        public array $sources,
        public array $contracts,
        public array $links,
        public array $issues,
    ) {}
}
