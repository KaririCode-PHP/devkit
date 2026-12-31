<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A hook of a property as its header declares it: the access it replaces, its signature and the form of its body. What
 * the body does is not read.
 *
 * @internal
 */
final readonly class PropertyHook
{
    public function __construct(
        public HookKind $kind,
        public string $signature,
        public HookBody $body,
        public bool $final,
        public bool $returnsByReference,
    ) {}
}
