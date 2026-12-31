<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\ComponentRepository;

/**
 * Holds what the command line of `kcode spec:check` asks for.
 *
 * @internal
 */
final readonly class SpecificationCheckRequest
{
    /** @param ComponentRepository|null $repository The component the project has to be, when the caller names one */
    public function __construct(
        public bool $json,
        public ?ComponentRepository $repository,
    ) {}
}
