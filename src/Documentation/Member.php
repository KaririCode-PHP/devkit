<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A property, a constant or an enum case that a type declares, with its type, value, hook block and whole
 * declaration as the source writes them.
 *
 * @internal
 */
final readonly class Member
{
    /** @param list<PropertyHook> $hooks */
    public function __construct(
        public MemberKind $kind,
        public string $name,
        public int $line,
        public ?string $type,
        public DeclarationPrefix $prefix,
        public ?string $value,
        public string $declaration,
        public ?string $hookBlock,
        public array $hooks,
    ) {}
}
