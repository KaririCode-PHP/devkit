<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a page of the portal shows of a declaration: the members that its surface lists as API. The kind, the
 * docblock and the relationships are the values of the export, which the portal does not read.
 *
 * @internal
 */
final readonly class ApiReference
{
    /**
     * @param list<ApiMember> $methods
     * @param list<ApiMember> $members Every other member
     */
    public function __construct(
        public string $name,
        public mixed $kind,
        public mixed $phpDoc,
        public mixed $relationships,
        public array $methods,
        public array $members,
    ) {}
}
