<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

final readonly class AuthenticatedScopePolicy
{
    private function __construct(public ScopePolicy $policy) {}

    /** @param list<string> $inventory */
    public static function verify(
        SignedPolicyEnvelope $envelope,
        PolicyIdentity $identity,
        string $trustedPublicKey,
        array $inventory,
    ): self {
        ScopePolicySignature::verify($envelope->json, $envelope->signature, $trustedPublicKey);

        return new self(ScopePolicy::fromJson(
            $envelope->json,
            $envelope->digest,
            $identity->repository,
            $identity->candidateCommit,
            $identity->specificationRevision,
            $inventory,
        ));
    }
}
