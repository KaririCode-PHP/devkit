<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Core\Decoded;

/**
 * Checks the trusted plan against the pinned catalog and authorized verifiers.
 * The catalog is experimental; membership does not establish applicability.
 *
 * @internal
 */
final readonly class TrustedPolicyEnforcement
{
    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 32;

    public function acceptsCatalog(TrustedPolicy $policy, string $catalogBytes): bool
    {
        if (\strlen($catalogBytes) > TrustedPolicyLoader::MAX_CATALOG_BYTES || ! hash_equals($policy->catalogSha256, hash('sha256', $catalogBytes))) {
            return false;
        }
        $ids = $this->catalogIds(Decoded::array(json_decode($catalogBytes, true, self::MAX_DEPTH)) ?? []);

        return null !== $ids && [] !== $policy->required && [] === array_diff_key($policy->required, $ids);
    }

    /**
     * @param array<array-key, mixed> $catalog
     *
     * @return array<array-key, true>|null
     */
    private function catalogIds(array $catalog): ?array
    {
        $requirements = Decoded::array($catalog['requirements'] ?? null);
        if ('0.1' !== ($catalog['schemaVersion'] ?? null) || null === $requirements || ! array_is_list($requirements)) {
            return null;
        }

        return $this->requirementIds($requirements);
    }

    /**
     * @param list<mixed> $requirements
     * @return array<array-key, true>|null
     */
    private function requirementIds(array $requirements): ?array
    {
        $ids = [];
        foreach (array_keys($requirements) as $key) {
            $requirement = Decoded::array($requirements[$key]);
            $id = Decoded::string($requirement['id'] ?? null);
            if (! \is_string($id) || '' === $id || isset($ids[$id])) {
                return null;
            }
            $ids[$id] = true;
        }

        return $ids;
    }

    /** Whether the context names an obligation of the policy, its catalog and the one verifier it authorizes for it. */
    public function acceptsContext(TrustedPolicy $policy, ObservationContext $expected): bool
    {
        $authorized = $policy->requirementVerifiers[$expected->requirementId] ?? null;

        return \array_key_exists($expected->requirementId, $policy->required)
            && $policy->catalogSha256 === $expected->subject->catalogSha256
            && null !== $authorized && isset($policy->verifiers[$authorized])
            && $authorized === $expected->verifier->id
            && hash_equals($policy->verifiers[$authorized], $expected->verifier->sha256);
    }
}
