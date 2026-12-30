<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a type shows to its users: the type itself first, then its methods and its other members.
 *
 * @internal
 */
final readonly class ApiSurface
{
    /** How many items count as API. */
    public int $candidates;

    /** How many of those have a docblock. */
    public int $documented;

    /** @param list<ApiItem> $items */
    public function __construct(
        public string $name,
        public array $items,
    ) {
        $candidates = array_filter($items, static fn(ApiItem $item): bool => $item->status->isApi());
        $this->candidates = \count($candidates);
        $this->documented = \count(array_filter($candidates, static fn(ApiItem $item): bool => $item->documented));
    }
}
