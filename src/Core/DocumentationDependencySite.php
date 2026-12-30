<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\DependencyRelation;

/**
 * Where a declaration states a dependency: the relation, its line and the member that states it, if any.
 *
 * @internal
 */
final readonly class DocumentationDependencySite
{
    public function __construct(
        public DependencyRelation $relation,
        public int $line,
        public ?string $member = null,
    ) {}
}
