<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use InvalidArgumentException;

/**
 * Resolves classification only; no control is waived by this prototype.
 * Both policies must be authenticated by the trusted admission boundary.
 */
final readonly class ConformanceProfileResolver
{
    public function __construct(private ScopePolicy $candidate, ScopePolicy $approved)
    {
        ScopePolicyVerifier::verify($candidate, $approved);
    }

    public function resolve(string $scope): ConformanceProfile
    {
        return $this->candidate->profiles[$scope]
            ?? throw new InvalidArgumentException('Scope is not approved: ' . $scope);
    }
}
