<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * The component an observation is about: its source, its locked dependencies and the catalog that names the requirement.
 *
 * @internal
 */
final readonly class ObservationSubject
{
    public function __construct(
        public string $repository,
        public string $revision,
        public string $catalogSha256,
        public string $lockSha256,
    ) {}
}
