<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\GitRevision;

/**
 * What a verified signing certificate says about the build it was issued for; null stands for a field it left out,
 * or whose value is not of the expected form.
 *
 * @internal
 */
final readonly class AttestedBuild
{
    public function __construct(
        public ?GitRevision $revision,
        public ?string $ref,
        public ?string $signer,
        public ?string $run,
    ) {}
}
