<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Core\Decoded;

/**
 * Holds an assessment to its policy: every obligation must be in the pinned catalog, and an observation may speak only
 * for an obligation of the plan and by the verifier authorized for it. The catalog is experimental: that a requirement
 * is in it does not say that the requirement applies.
 *
 * @internal
 */
final readonly class TrustedPolicyEnforcement
{
    /** The version of the catalog that a policy is checked against. */
    private const string CATALOG_VERSION = '0.1';

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 32;

    public function acceptsCatalog(TrustedPolicy $policy, string $catalogBytes): bool
    {
        if (\strlen($catalogBytes) > TrustedPolicyLoader::MAX_CATALOG_BYTES || ! $policy->catalogSha256->matches($catalogBytes)) {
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
        if (self::CATALOG_VERSION !== ($catalog['schemaVersion'] ?? null) || null === $requirements || ! array_is_list($requirements)) {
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
            && $policy->catalogSha256->equals($expected->subject->catalogSha256)
            && null !== $authorized && isset($policy->verifiers[$authorized])
            && $authorized === $expected->verifier->id
            && $policy->verifiers[$authorized]->equals($expected->verifier->sha256);
    }
}
