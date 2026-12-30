<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The header of a property hook; what its body does is not read.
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
