<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The evidence files of an inventory by path and digest: the portal lists them and never shows what they hold.
 *
 * @internal
 */
final readonly class EvidenceIndex
{
    /** @var list<Source> */
    public array $sources;

    public function __construct(Inventory $inventory)
    {
        $this->sources = array_values(array_filter($inventory->sources, static fn(Source $source): bool => SourceRole::Evidence === $source->role));
    }
}
