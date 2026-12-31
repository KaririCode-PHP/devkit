<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Reads the policy of an assessment from its document, whose schema is version 0.2. A plan that names no obligation,
 * leaves one without a registered verifier, or lacks one that its experimental level needs is refused whole.
 *
 * @internal
 */
final class TrustedPolicyReader
{
    /** The fields of a policy; `experimentalLevel` may stand beside them. */
    private const array FIELDS = ['schemaVersion', 'specification', 'arfa', 'catalogSha256', 'required', 'verifiers', 'requirementVerifiers'];

    /** Policy format and architecture version shared by the two experimental catalogs. */
    private const array SUPPORTED = ['schemaVersion' => '0.2', 'arfa' => '1.3'];

    /** The additional Core obligations of each reviewed catalog, inherited by every higher level. */
    private const array CORE_ADDITIONS = [
        '4.8.1' => [],
        '4.12.0' => ['A1', 'ERROR-COMPLETENESS'],
    ];

    /** What each level of the experimental catalog adds to the one below it, at specification e457f38. */
    private const array OBLIGATIONS = [
        1 => ['I1', 'I2', 'I3', 'I4', 'A2', 'A3', 'L1-DPO', 'L1-SYNC', 'L1-PROTOCOL'],
        2 => ['L2-FUTURE', 'L2-LOOP', 'L2-PIPELINE', 'L2-IO', 'L2-DOC', 'L2-DETECT'],
        3 => ['L3-WORKER', 'L3-STREAM', 'L3-METRICS', 'L3-ADAPT'],
    ];

    /** The last of the obligations D01, D02 and so on that each level asks for. */
    private const array LAST_NUMBERED = [1 => 13, 2 => 19, 3 => 24];

    /** @param array<array-key, mixed> $input */
    public static function read(array $input): ?TrustedPolicy
    {
        if (! self::hasSupportedForm($input)) {
            return null;
        }
        $catalogSha256 = Sha256::tryFrom(Decoded::string($input['catalogSha256']) ?? '');
        $required = self::obligations($input['required']);
        $verifiers = self::verifiers($input['verifiers']);
        $bindings = Decoded::stringMap($input['requirementVerifiers']) ?? [];
        $complete = [] !== $required && self::coversItsLevel($input, $required) && self::binds($bindings, $required, $verifiers);

        return $complete && $catalogSha256 instanceof Sha256 ? new TrustedPolicy($catalogSha256, $required, $verifiers, $bindings) : null;
    }

    /** @param array<array-key, mixed> $policy */
    private static function hasSupportedForm(array $policy): bool
    {
        $fields = array_keys($policy);

        return [] === array_diff(self::FIELDS, $fields) && [] === array_diff($fields, self::FIELDS, ['experimentalLevel'])
            && array_all(self::SUPPORTED, static fn(string $value, string $field): bool => $value === $policy[$field]);
    }

    /**
     * Whether the policy requires at least what the level it declares asks for; one that declares none is free.
     *
     * @param array<array-key, mixed> $policy
     * @param array<string, bool>     $required
     */
    private static function coversItsLevel(array $policy, array $required): bool
    {
        $additions = self::CORE_ADDITIONS[Decoded::string($policy['specification']) ?? ''] ?? null;
        if (null === $additions) {
            return false;
        }
        if (! \array_key_exists('experimentalLevel', $policy)) {
            return true;
        }
        $level = Decoded::int($policy['experimentalLevel']) ?? 0;
        if (! isset(self::OBLIGATIONS[$level])) {
            return false;
        }

        $ids = array_merge($additions, ...\array_slice(self::OBLIGATIONS, 0, $level));
        foreach (range(1, self::LAST_NUMBERED[$level]) as $number) {
            $ids[] = \sprintf('D%02d', $number);
        }

        return array_all($ids, static fn(string $id): bool => isset($required['ARFA-1.3-' . $id]));
    }

    /** @return array<string, bool> Empty when an obligation has no name or does not say whether observed evidence is enough */
    private static function obligations(mixed $value): array
    {
        $obligations = [];
        $entries = Decoded::map($value) ?? [];
        foreach (array_keys($entries) as $id) {
            $enough = Decoded::bool($entries[$id]);
            if ('' === $id || null === $enough) {
                return [];
            }
            $obligations[$id] = $enough;
        }

        return $obligations;
    }

    /** @return array<string, Sha256> The digest of each verifier; empty when one has no name or no digest */
    private static function verifiers(mixed $value): array
    {
        $verifiers = [];
        foreach (Decoded::stringMap($value) ?? [] as $id => $digits) {
            $digest = Sha256::tryFrom($digits);
            if ('' === $id || ! $digest instanceof Sha256) {
                return [];
            }
            $verifiers[$id] = $digest;
        }

        return $verifiers;
    }

    /**
     * Whether each obligation, and nothing else, names one registered verifier.
     *
     * @param array<string, string> $bindings
     * @param array<string, bool>   $required
     * @param array<string, Sha256> $verifiers
     */
    private static function binds(array $bindings, array $required, array $verifiers): bool
    {
        return [] === array_diff_key($required, $bindings) && [] === array_diff_key($bindings, $required)
            && array_all($bindings, static fn(string $id): bool => isset($verifiers[$id]));
    }
}
