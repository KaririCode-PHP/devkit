<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

/**
 * What the command line of `kcode spec:check` asks for.
 *
 * @internal
 */
final readonly class SpecificationCheckRequest
{
    /** @param string|null $repository The repository the project has to be, as `owner/name` */
    public function __construct(
        public bool $json,
        public ?string $repository,
    ) {}
}
