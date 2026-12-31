<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\BundledSpecificationException;
use KaririCode\Devkit\ValueObject\PackageName;

/**
 * Gives the lowest ASVS level that the specification accepts for a package (§22), as its manifest states it: one level
 * for every package, and a higher one for each component that the manifest names.
 *
 * @internal
 */
final readonly class SpecificationAsvsMinimums
{
    /** @param array<string, int> $components The higher level of each component, by the name of its package */
    private function __construct(
        public int $default,
        public array $components,
    ) {}

    /**
     * The levels a manifest states; null for a manifest older than the rule, which states none.
     *
     * @param array<array-key, mixed> $security The `rules.security` entry of the manifest
     * @param list<int>               $levels   The ASVS levels a component may declare
     */
    public static function read(array $security, array $levels): ?self
    {
        if (! \array_key_exists('asvsMinimums', $security)) {
            return null;
        }

        $data = Decoded::array($security['asvsMinimums']);
        $default = Decoded::int($data['default'] ?? null);
        $components = Decoded::array($data['components'] ?? null);
        if (null === $data || 2 !== \count($data) || null === $default || ! \in_array($default, $levels, true) || null === $components || [] === $components) {
            throw BundledSpecificationException::invalidField('rules.security.asvsMinimums');
        }

        return new self($default, self::components($components, $default, $levels));
    }

    /**
     * @param array<array-key, mixed> $values
     * @param list<int>               $levels
     *
     * @return array<string, int>
     */
    private static function components(array $values, int $default, array $levels): array
    {
        $components = [];
        foreach ($values as $name => $level) {
            if (! \is_string($name) || 1 !== preg_match('/\\A[a-z][a-z0-9-]*\\z/', $name)
                || ! \is_int($level) || $level <= $default || ! \in_array($level, $levels, true)) {
                throw BundledSpecificationException::invalidField('rules.security.asvsMinimums.components');
            }
            $components[$name] = $level;
        }

        return $components;
    }

    /** The level of the component a package is, or the one of every other package. */
    public function minimumFor(PackageName $package): int
    {
        $level = ComponentRepository::VENDOR === $package->vendor ? $this->components[$package->project] ?? null : null;

        return $level ?? $this->default;
    }
}
