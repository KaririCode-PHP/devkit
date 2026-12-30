<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A property, a constant or an enum case as a declaration has it, and the type that declares it.
 *
 * @internal
 */
final readonly class ComposedMember
{
    public function __construct(
        public Member $member,
        public Symbol $owner,
        public Origin $origin,
    ) {}
}
