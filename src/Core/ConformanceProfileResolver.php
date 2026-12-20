<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use InvalidArgumentException;

final readonly class ConformanceProfileResolver
{
    public function __construct(
        private AuthenticatedScopePolicy $candidate,
        AuthenticatedScopePolicy $approved,
    ) {
        ScopePolicyVerifier::verify($candidate->policy, $approved->policy);
    }

    public function resolve(string $scope): ConformanceProfile
    {
        return $this->candidate->policy->profiles[$scope]
            ?? throw new InvalidArgumentException('Scope is not approved: ' . $scope);
    }
}
