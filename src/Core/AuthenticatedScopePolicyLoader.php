<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Trust inputs must be supplied by the independent admission runner.
 */
final readonly class AuthenticatedScopePolicyLoader
{
    public function __construct(private string $publicKey) {}

    /**
     * @param list<string> $inventory
     */
    public function load(
        string $json,
        string $signature,
        string $digest,
        string $repository,
        string $candidateCommit,
        string $specificationRevision,
        array $inventory,
    ): ScopePolicy {
        ScopePolicySignature::verify($json, $signature, $this->publicKey);

        return ScopePolicy::fromJson(
            $json,
            $digest,
            $repository,
            $candidateCommit,
            $specificationRevision,
            $inventory,
        );
    }
}
