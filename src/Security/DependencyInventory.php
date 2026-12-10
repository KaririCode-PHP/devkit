<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use JsonException;

/**
 * The packages a CycloneDX SBOM written by `kcode sbom` lists, with the scopes and licenses it states.
 * Only that format is read, and strictly: a document that is not fully understood is refused, not guessed at.
 */
final readonly class DependencyInventory
{
    /** In the order of the lock sections: what ships, what develops the project, what the DevKit toolchain installs. */
    public const array SCOPES = ['runtime', 'development', 'toolchain'];

    public const array TOOLCHAIN = ['inventoried', 'inventoried-without-manifest', 'not-inventoried'];

    private const int MAX_BYTES = 16_777_216;
    private const int MAX_PACKAGES = 20_000;
    private const string SEGMENT = '/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,99}\z/';
    private const string TEXT = '/\A[\x21-\x7E]{1,128}\z/';

    /**
     * @param string $toolchain One of TOOLCHAIN: whether the toolchain lock and its manifest were read
     * @param list<string> $unresolved Requirements of the project itself that no locked package satisfies
     * @param list<array{name: string, version: string, scopes: list<string>, licenses: list<string>, unidentified: list<string>, unresolved: list<string>}> $packages
     *        `licenses` holds SPDX identifiers, `unidentified` any other declared license text
     */
    private function __construct(
        public string $name,
        public string $version,
        public string $toolchain,
        public array $unresolved,
        public array $packages,
    ) {
    }

    public static function fromCycloneDx(string $bytes): self
    {
        [$root, $properties, $components] = self::sections(self::decode($bytes));
        $toolchain = self::toolchain($properties);
        // A project without a package name is called after its directory, whose name is not a package name.
        $subject = self::identity(isset($root['group']) ? $root : ['name' => 'project'] + $root);
        $packages = self::packages($components);

        return new self(
            isset($root['group']) ? $subject['name'] : self::printable($root['name'] ?? null, '(unnamed project)'),
            $subject['version'],
            $toolchain,
            self::properties($root['properties'] ?? null)['unresolvedRequirement'] ?? [],
            $packages,
        );
    }

    /**
     * The decoded document, once it is a CycloneDX 1.5 SBOM.
     * @return array<array-key, mixed>
     */
    private static function decode(string $bytes): array
    {
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('SBOM exceeds size limit.');
        }

        try {
            $document = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('Invalid SBOM JSON.');
        }
        if (! \is_array($document) || 'CycloneDX' !== ($document['bomFormat'] ?? null) || '1.5' !== ($document['specVersion'] ?? null)) {
            throw new InvalidArgumentException('Not a CycloneDX 1.5 SBOM of kcode sbom.');
        }

        return $document;
    }

    /**
     * The project the SBOM describes, the properties of the SBOM and the components it lists, once all are
     * present and the components are within the limit.
     * @param array<array-key, mixed> $document
     * @return array{array<array-key, mixed>, mixed, list<mixed>}
     */
    private static function sections(array $document): array
    {
        $metadata = $document['metadata'] ?? null;
        $components = $document['components'] ?? null;
        if (! \is_array($metadata) || ! \is_array($metadata['component'] ?? null) || ! \is_array($components) || ! array_is_list($components)
            || \count($components) > self::MAX_PACKAGES) {
            throw new InvalidArgumentException('Not a CycloneDX 1.5 SBOM of kcode sbom.');
        }

        return [$metadata['component'], $metadata['properties'] ?? null, $components];
    }

    /** One of TOOLCHAIN, which the properties of the SBOM must state once. */
    private static function toolchain(mixed $properties): string
    {
        $toolchain = self::properties($properties)['toolchain'] ?? [];
        if (1 !== \count($toolchain) || ! \in_array($toolchain[0], self::TOOLCHAIN, true)) {
            throw new InvalidArgumentException('The SBOM does not state whether the toolchain was inventoried.');
        }

        return $toolchain[0];
    }

    /**
     * @param list<mixed> $components
     * @return list<array{name: string, version: string, scopes: list<string>, licenses: list<string>, unidentified: list<string>, unresolved: list<string>}>
     */
    private static function packages(array $components): array
    {
        $packages = [];
        $seen = [];
        foreach ($components as $component) {
            if (! \is_array($component)) {
                throw new InvalidArgumentException('Invalid SBOM component.');
            }
            $properties = self::properties($component['properties'] ?? null);
            $scopes = $properties['scope'] ?? [];
            $package = self::identity($component);
            $key = strtolower($package['name']) . '@' . $package['version'];
            if (! self::supported($scopes) || isset($seen[$key])) {
                throw new InvalidArgumentException('An SBOM component has no supported scope or is listed twice.');
            }
            $seen[$key] = true;
            $packages[] = $package + ['scopes' => $scopes] + self::licenses($component['licenses'] ?? [])
                + ['unresolved' => $properties['unresolvedRequirement'] ?? []];
        }
        self::oneVersionPerLock($packages);

        return $packages;
    }

    /**
     * A lock resolves one version of a package: runtime and development come from the project lock, toolchain from
     * its own. An SBOM that lists one name at two versions in the same lock was not written from locks, and the
     * findings of an audit, which name packages and not versions, could not be told apart between the two.
     * @param list<array{name: string, version: string, scopes: list<string>, licenses: list<string>, unidentified: list<string>, unresolved: list<string>}> $packages
     */
    private static function oneVersionPerLock(array $packages): void
    {
        $locked = [];
        foreach ($packages as $package) {
            foreach (array_unique(array_map(static fn (string $scope): string => 'toolchain' === $scope ? 'toolchain' : 'project', $package['scopes'])) as $lock) {
                $key = $lock . ' ' . strtolower($package['name']);
                if (isset($locked[$key])) {
                    throw new InvalidArgumentException('An SBOM lists one package at two versions in one lock.');
                }
                $locked[$key] = true;
            }
        }
    }

    /**
     * Whether the scopes of a component name at least one scope, each of them supported and named once.
     * @param list<string> $scopes
     */
    private static function supported(array $scopes): bool
    {
        return [] !== $scopes && [] === array_diff($scopes, self::SCOPES) && \count($scopes) === \count(array_unique($scopes));
    }

    /**
     * @param array<array-key, mixed> $component
     * @return array{name: string, version: string}
     */
    private static function identity(array $component): array
    {
        $name = self::name($component['group'] ?? null, $component['name'] ?? null);
        $version = $component['version'] ?? null;
        if (null === $name || ! \is_string($version) || 1 !== preg_match(self::TEXT, $version)) {
            throw new InvalidArgumentException('An SBOM component has no usable name or version.');
        }

        return ['name' => $name, 'version' => $version];
    }

    /** The name of a package, with its group when it has one; null when either is no name segment. */
    private static function name(mixed $group, mixed $name): ?string
    {
        if (! \is_string($name) || 1 !== preg_match(self::SEGMENT, $name) || (null !== $group && (! \is_string($group) || 1 !== preg_match(self::SEGMENT, $group)))) {
            return null;
        }

        return null === $group ? $name : $group . '/' . $name;
    }

    /**
     * @return array<string, list<string>> Values of the `kariricode:devkit:` properties by short name, in document order
     */
    private static function properties(mixed $properties): array
    {
        if (null === $properties) {
            return [];
        }
        if (! \is_array($properties) || ! array_is_list($properties) || \count($properties) > 1_000) {
            throw new InvalidArgumentException('Invalid SBOM properties.');
        }
        $values = [];
        foreach ($properties as $property) {
            [$name, $value] = self::property($property);
            if (str_starts_with($name, 'kariricode:devkit:')) {
                if (1 !== preg_match(self::TEXT, $value)) {
                    throw new InvalidArgumentException('Invalid SBOM property value.');
                }
                $values[substr($name, 18)][] = $value;
            }
        }

        return $values;
    }

    /** @return array{string, string} The name and the value of a property */
    private static function property(mixed $property): array
    {
        $name = \is_array($property) ? $property['name'] ?? null : null;
        $value = \is_array($property) ? $property['value'] ?? null : null;
        if (! \is_string($name) || ! \is_string($value)) {
            throw new InvalidArgumentException('Invalid SBOM property.');
        }

        return [$name, $value];
    }

    /**
     * A license text comes from the package that declares it, so only short printable text is repeated.
     * @return array{licenses: list<string>, unidentified: list<string>}
     */
    private static function licenses(mixed $entries): array
    {
        if (! \is_array($entries) || ! array_is_list($entries) || \count($entries) > 64) {
            throw new InvalidArgumentException('Invalid SBOM license list.');
        }
        $licenses = [];
        $unidentified = [];
        foreach ($entries as $entry) {
            [$id, $name] = self::license($entry);
            if (\is_string($id) && null === $name && 1 === preg_match('/\A[A-Za-z0-9.+-]{1,64}\z/', $id)) {
                $licenses[] = $id;
            } elseif (\is_string($name) && null === $id) {
                $unidentified[] = self::printable($name, '(license text not shown)');
            } else {
                throw new InvalidArgumentException('Invalid SBOM license.');
            }
        }

        return ['licenses' => $licenses, 'unidentified' => $unidentified];
    }

    /** @return array{mixed, mixed} The identifier and the name of the license of an entry; null for one it does not give */
    private static function license(mixed $entry): array
    {
        $license = \is_array($entry) ? $entry['license'] ?? null : null;

        return \is_array($license) ? [$license['id'] ?? null, $license['name'] ?? null] : [null, null];
    }

    /** Text of the SBOM when it is short printable text, which can be shown as it is; the placeholder otherwise. */
    private static function printable(mixed $text, string $placeholder): string
    {
        return \is_string($text) && 1 === preg_match('/\A[\x20-\x7E]{1,128}\z/', $text) ? $text : $placeholder;
    }
}
