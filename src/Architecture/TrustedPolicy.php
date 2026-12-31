<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Tells an assessment what it has to prove and who may prove it: the obligations of the plan, the verifiers it registers
 * and which of them may speak for each obligation.
 *
 * @internal
 */
final readonly class TrustedPolicy
{
    /**
     * @param Sha256                $catalogSha256        The catalog that names the obligations
     * @param array<string, bool>   $required             Whether observed evidence is enough, by obligation
     * @param array<string, Sha256> $verifiers            The digest of the code of each verifier
     * @param array<string, string> $requirementVerifiers The verifier of each obligation
     */
    public function __construct(
        public Sha256 $catalogSha256,
        public array $required,
        public array $verifiers,
        public array $requirementVerifiers,
    ) {}
}
