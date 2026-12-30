<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\BundledSpecificationException;

/**
 * Mandatory ASVS floors extracted from §22 by the specification's manifest generator.
 * A repository identity supplied by an independent owner is compared with the candidate package name,
 * not inferred from mutable candidate metadata. The caller must authenticate the expected repository.
 *
 * @internal
 */
final readonly class SpecificationAsvsMinimums
{
    private const string VENDOR = 'kariricode/';

    /** @param array<string, int> $components */
    private function __construct(
        public int $default,
        public array $components,
    ) {}

    /**
     * A historical manifest without this field does not express the floors.
     *
     * @param array<array-key, mixed> $security
     * @param list<int> $levels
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

    /** @param array<array-key, mixed> $values
     * @param list<int> $levels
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

    public function minimumFor(string $package): ?int
    {
        if (1 !== preg_match('/\\A[a-z0-9]+(?:[_.-][a-z0-9]+)*\\/[a-z0-9]+(?:(?:[_.]|-{1,2})[a-z0-9]+)*\\z/', $package)) {
            return null;
        }

        return str_starts_with($package, self::VENDOR)
            ? ($this->components[substr($package, \strlen(self::VENDOR))] ?? $this->default)
            : $this->default;
    }

    public static function repositoryComponent(string $repository): ?string
    {
        return 1 === preg_match('/\\AKaririCode-PHP\\/([a-z][a-z0-9-]*)\\z/i', $repository, $match)
            ? strtolower($match[1])
            : null;
    }

    public static function matchesRepository(string $package, string $repository): bool
    {
        $component = self::repositoryComponent($repository);

        return null !== $component && 'kariricode/' . $component === $package;
    }
}
