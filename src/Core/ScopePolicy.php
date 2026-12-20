<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use InvalidArgumentException;
use JsonException;

/**
 * Structural validation only. The expected digest must come from a trusted
 * independent policy authority, never from the candidate checkout.
 */
final readonly class ScopePolicy
{
    /**
     * @param array<string, ConformanceProfile> $profiles
     * @param array<string, string> $rationales
     */
    private function __construct(
        public array $profiles,
        public PolicyIdentity $identity,
        public string $digest,
        public array $rationales,
    ) {}

    /**
     * @param list<string> $inventory Independently enumerated Composer scope paths
     * @throws JsonException
     * @throws InvalidArgumentException
     */
    public static function fromJson(
        string $json,
        string $expectedDigest,
        string $repository,
        string $candidateCommit,
        string $specificationRevision,
        array $inventory,
    ): self {
        if (! hash_equals($expectedDigest, hash('sha256', $json))) {
            throw new InvalidArgumentException('Scope policy digest mismatch');
        }

        $policy = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($policy)
            || count($policy) !== 5
            || ($policy['schemaVersion'] ?? null) !== '0.1'
            || ($policy['repository'] ?? null) !== $repository
            || ($policy['candidateCommit'] ?? null) !== $candidateCommit
            || ($policy['specificationRevision'] ?? null) !== $specificationRevision
            || ! preg_match('/^[a-f0-9]{40}$/D', $candidateCommit)
            || ! preg_match('/^[a-f0-9]{40}$/D', $specificationRevision)
            || ! preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~D', $repository)
            || ! is_array($policy['scopes'] ?? null)
            || ! array_is_list($policy['scopes'])
            || [] === $policy['scopes']
        ) {
            throw new InvalidArgumentException('Invalid scope policy envelope');
        }

        $profiles = [];
        $rationales = [];
        foreach ($policy['scopes'] as $scope) {
            if (! is_array($scope)
                || count($scope) !== 3
                || ! is_string($scope['path'] ?? null)
                || ! preg_match('~^(\\.|[A-Za-z0-9_-][A-Za-z0-9_.-]*(/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*)$~D', $scope['path'])
                || ! is_string($scope['profile'] ?? null)
                || ! is_string($scope['rationale'] ?? null)
                || '' === trim($scope['rationale'])
            ) {
                throw new InvalidArgumentException('Invalid scope entry');
            }

            $profile = ConformanceProfile::tryFrom($scope['profile']);
            if (null === $profile || isset($profiles[$scope['path']])) {
                throw new InvalidArgumentException('Unknown profile or duplicate scope');
            }

            $profiles[$scope['path']] = $profile;
            $rationales[$scope['path']] = $scope['rationale'];
        }

        $actual = array_map(strval(...), array_keys($profiles));
        sort($actual, SORT_STRING);
        sort($inventory, SORT_STRING);
        if ($actual !== $inventory) {
            throw new InvalidArgumentException('Scope policy does not cover exact inventory');
        }

        return new self($profiles, new PolicyIdentity($repository, $candidateCommit, $specificationRevision), $expectedDigest, $rationales);
    }
}
