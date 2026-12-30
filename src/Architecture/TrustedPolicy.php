<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * The obligations of an assessment plan, the verifiers it registers and which of them may speak for each obligation.
 *
 * @internal
 */
final readonly class TrustedPolicy
{
    /**
     * @param string                $catalogSha256        The catalog that names the obligations
     * @param array<string, bool>   $required             Whether observed evidence is enough, by obligation
     * @param array<string, string> $verifiers            The SHA-256 of each verifier
     * @param array<string, string> $requirementVerifiers The verifier of each obligation
     */
    public function __construct(
        public string $catalogSha256,
        public array $required,
        public array $verifiers,
        public array $requirementVerifiers,
    ) {}
}
