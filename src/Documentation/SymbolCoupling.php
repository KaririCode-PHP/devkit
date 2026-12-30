<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A declaration in the dependency graph: how many others depend on it, and on how many it depends that the
 * inventory declares once, not at all, or more than once.
 *
 * @internal
 */
final readonly class SymbolCoupling
{
    public function __construct(
        public Symbol $symbol,
        public int $incoming,
        public int $outgoing,
        public int $external,
        public int $ambiguous,
    ) {}
}
