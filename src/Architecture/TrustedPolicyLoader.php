<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use JsonException;
use KaririCode\Devkit\Core\Decoded;

/**
 * Loads a bounded experimental policy from bytes authenticated by an
 * independently supplied SHA-256 pin. Never trust a pin from the candidate.
 *
 * @internal
 *
 * @phpstan-type TrustedPolicy array{schemaVersion: string, specification: string, arfa: string, catalogSha256: string, required: array<string, bool>, verifiers: array<string, string>, requirementVerifiers: array<string, string>}
 * @psalm-type TrustedPolicy array{schemaVersion: string, specification: string, arfa: string, catalogSha256: string, required: array<string, bool>, verifiers: array<string, string>, requirementVerifiers: array<string, string>}
 */
final readonly class TrustedPolicyLoader
{
    /** @return TrustedPolicy|null A pinned policy whose obligations are present in the catalog. */
    public function loadPlan(string $bytes, string $trustedDigest, string $catalogBytes): ?array
    {
        $policy = $this->load(bytes: $bytes, trustedDigest: $trustedDigest, catalogBytes: $catalogBytes);

        return null !== $policy && new TrustedPolicyEnforcement()->acceptsCatalog($policy, $catalogBytes) ? $policy : null;
    }

    /** @return TrustedPolicy|null */
    public function load(string $bytes, string $trustedDigest, string $catalogBytes): ?array
    {
        if (! $this->authenticates(bytes: $bytes, trustedDigest: $trustedDigest, catalogBytes: $catalogBytes)) {
            return null;
        }

        try {
            $policy = Decoded::array(json_decode($bytes, true, 16, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            return null;
        }

        if (\is_array($policy) && \array_key_exists('experimentalLevel', $policy)) {
            if (! $this->coversLevel($policy['experimentalLevel'], $policy['required'] ?? null)) {
                return null;
            }
            unset($policy['experimentalLevel']);
        }

        if (! $this->accepts($policy) || ! hash_equals($policy['catalogSha256'], hash('sha256', $catalogBytes))) {
            return null;
        }

        return $policy;
    }

    private function authenticates(string $bytes, string $trustedDigest, string $catalogBytes): bool
    {
        return \strlen($bytes) <= 1_048_576
            && \strlen($catalogBytes) <= 8_388_608
            && hash_equals($trustedDigest, hash('sha256', $bytes));
    }

    /**
     * @phpstan-assert-if-true TrustedPolicy $policy
     * @psalm-assert-if-true TrustedPolicy $policy
     */
    private function accepts(mixed $policy): bool
    {
        if (! \is_array($policy) || 7 !== \count($policy)) {
            return false;
        }

        return $this->hasSupportedVersions($policy)
            && $this->digest($policy['catalogSha256'] ?? null)
            && $this->map($policy['required'] ?? null, false)
            && $this->hasScopedVerifiers($policy);
    }

    /** @param array<array-key, mixed> $policy */
    private function hasScopedVerifiers(array $policy): bool
    {
        return $this->map($policy['verifiers'] ?? null, true)
            && $this->bindings(
                bindings: $policy['requirementVerifiers'] ?? null,
                required: $policy['required'] ?? null,
                verifiers: $policy['verifiers'] ?? null,
            );
    }

    /** @param array<array-key, mixed> $policy */
    private function hasSupportedVersions(array $policy): bool
    {
        return '0.2' === ($policy['schemaVersion'] ?? null)
            && '4.8.1' === ($policy['specification'] ?? null)
            && '1.3' === ($policy['arfa'] ?? null);
    }

    /** Cumulative floor for the experimental catalog at specification e457f38. */
    private function coversLevel(mixed $level, mixed $required): bool
    {
        if (! \is_array($required) || ! \in_array($level, [1, 2, 3], true)) {
            return false;
        }

        $ids = ['I1', 'I2', 'I3', 'I4', 'A2', 'A3', 'L1-DPO', 'L1-SYNC', 'L1-PROTOCOL'];
        if ($level >= 2) {
            $ids = [...$ids, 'L2-FUTURE', 'L2-LOOP', 'L2-PIPELINE', 'L2-IO', 'L2-DOC', 'L2-DETECT'];
        }
        if (3 === $level) {
            $ids = [...$ids, 'L3-WORKER', 'L3-STREAM', 'L3-METRICS', 'L3-ADAPT'];
        }
        $last = [1 => 13, 2 => 19, 3 => 24][$level];
        foreach (range(1, $last) as $number) {
            $ids[] = \sprintf('D%02d', $number);
        }

        return array_all($ids, static fn(string $id): bool => isset($required['ARFA-1.3-' . $id]));
    }

    private function bindings(mixed $bindings, mixed $required, mixed $verifiers): bool
    {
        return \is_array($bindings) && \is_array($required) && \is_array($verifiers)
            && [] === array_diff_key($required, $bindings) && [] === array_diff_key($bindings, $required)
            && array_all($bindings, static fn(mixed $id): bool => \is_string($id) && isset($verifiers[$id]));
    }

    private function digest(mixed $value): bool
    {
        return \is_string($value) && 1 === preg_match('/\\A[a-f0-9]{64}\\z/', $value);
    }

    private function map(mixed $value, bool $digests): bool
    {
        if (! \is_array($value) || [] === $value) {
            return false;
        }

        return array_all($value, fn(mixed $entry, int|string $id): bool => \is_string($id) && '' !== $id && ($digests ? $this->digest($entry) : \is_bool($entry)));
    }
}
