<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;

/** Owner-authorized control-to-verifier bindings, not an assertion that a verifier ran. */
final readonly class PortalVerifierRegistry
{
    /** @param array<string, string> $bindings */
    private function __construct(
        public string $ownerDigest,
        public string $digest,
        private PortalPolicy $policy,
        public array $bindings,
    ) {}

    /**
     * Both the scope and registry digest come from an authenticated owner channel,
     * independently of the candidate. The registry cannot alter the required controls.
     */
    public static function load(PortalScope $scope, string $bytes, string $expectedDigest): self
    {
        $bindings = TrustedPolicyLoader::portalVerifierBindings($scope, $bytes, $expectedDigest);

        return new self($scope->ownerDigest, $expectedDigest, $scope->policy, $bindings);
    }

    public function verifierDigest(string $control, string $verifier): string
    {
        if (($this->bindings[$control] ?? null) !== $verifier) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }

        return $this->policy->toolchain[$verifier];
    }
}
