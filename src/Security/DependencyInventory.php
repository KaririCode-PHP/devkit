<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidDependencyInventoryException;
use KaririCode\Devkit\Exception\InvalidDependencyInventoryMetadataException;

/**
 * The packages a CycloneDX SBOM written by `kcode sbom` lists, with the scopes and licenses it states.
 * Only that format is read, and strictly: a document that is not fully understood is refused, not guessed at.
 *
 * @internal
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
    ) {}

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
            throw InvalidDependencyInventoryException::sizeExceeded();
        }

        try {
            $document = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $failure) {
            throw InvalidDependencyInventoryException::invalidJson($failure);
        }
        if (! \is_array($document) || 'CycloneDX' !== ($document['bomFormat'] ?? null) || '1.5' !== ($document['specVersion'] ?? null)) {
            throw InvalidDependencyInventoryException::unsupportedDocument();
        }

        return $document;
    }

    /**
     * The project the SBOM describes, the properties of the SBOM and the components it lists, once all are
     * present and the components are within the limit.
     * @param array<array-key, mixed> $document
     * @return array{array<array-key, mixed>, array<string, list<string>>, list<mixed>}
     */
    private static function sections(array $document): array
    {
        $metadata = Decoded::array($document['metadata'] ?? null);
        $root = Decoded::array($metadata['component'] ?? null);
        $components = Decoded::array($document['components'] ?? null);
        if (null === $root || null === $components || ! array_is_list($components) || \count($components) > self::MAX_PACKAGES) {
            throw InvalidDependencyInventoryException::unsupportedDocument();
        }

        return [$root, self::properties($metadata['properties'] ?? null), $components];
    }

    /**
     * One of TOOLCHAIN, which the properties of the SBOM must state once.
     * @param array<string, list<string>> $properties
     */
    private static function toolchain(array $properties): string
    {
        $toolchain = $properties['toolchain'] ?? [];
        if (1 !== \count($toolchain) || ! \in_array($toolchain[0], self::TOOLCHAIN, true)) {
            throw InvalidDependencyInventoryException::missingToolchainState();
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
        foreach (array_keys($components) as $position) {
            $component = Decoded::array($components[$position]) ?? throw InvalidDependencyInventoryException::invalidComponent();
            $properties = self::properties($component['properties'] ?? null);
            $scopes = $properties['scope'] ?? [];
            $package = self::identity($component);
            $key = strtolower($package['name']) . '@' . $package['version'];
            if (! self::supported($scopes) || isset($seen[$key])) {
                throw InvalidDependencyInventoryException::invalidComponentScope();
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
            foreach (array_unique(array_map(static fn(string $scope): string => 'toolchain' === $scope ? 'toolchain' : 'project', $package['scopes'])) as $lock) {
                $key = $lock . ' ' . strtolower($package['name']);
                if (isset($locked[$key])) {
                    throw InvalidDependencyInventoryException::conflictingLockVersions();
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
            throw InvalidDependencyInventoryException::invalidComponentIdentity();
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
            throw InvalidDependencyInventoryMetadataException::invalidProperties();
        }
        $values = [];
        foreach (array_keys($properties) as $position) {
            [$name, $value] = self::property($properties[$position]);
            if (str_starts_with($name, 'kariricode:devkit:')) {
                if (1 !== preg_match(self::TEXT, $value)) {
                    throw InvalidDependencyInventoryMetadataException::invalidPropertyValue();
                }
                $values[substr($name, 18)][] = $value;
            }
        }

        return $values;
    }

    /** @return array{string, string} The name and the value of a property */
    private static function property(mixed $property): array
    {
        $fields = Decoded::array($property);
        $name = Decoded::string($fields['name'] ?? null);
        $value = Decoded::string($fields['value'] ?? null);
        if (null === $name || null === $value) {
            throw InvalidDependencyInventoryMetadataException::invalidProperty();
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
            throw InvalidDependencyInventoryMetadataException::invalidLicenseList();
        }
        $licenses = [];
        $unidentified = [];
        foreach (array_keys($entries) as $position) {
            [$identified, $text] = self::license($entries[$position]);
            if ($identified) {
                $licenses[] = $text;
            } else {
                $unidentified[] = $text;
            }
        }

        return ['licenses' => $licenses, 'unidentified' => $unidentified];
    }

    /** @return array{bool, string} Whether the entry identifies its license, and the identifier or the printable name */
    private static function license(mixed $entry): array
    {
        $license = Decoded::array(Decoded::array($entry)['license'] ?? null) ?? [];

        return self::licenseOf($license['id'] ?? null, $license['name'] ?? null);
    }

    /**
     * A license is given by an identifier or by a name, never both; null stands for one it does not give.
     * @return array{bool, string}
     */
    private static function licenseOf(mixed $id, mixed $name): array
    {
        return match (true) {
            \is_string($id) && null === $name && 1 === preg_match('/\A[A-Za-z0-9.+-]{1,64}\z/', $id) => [true, $id],
            \is_string($name) && null === $id => [false, self::printable($name, '(license text not shown)')],
            default => throw InvalidDependencyInventoryMetadataException::invalidLicense(),
        };
    }

    /** Text of the SBOM when it is short printable text, which can be shown as it is; the placeholder otherwise. */
    private static function printable(mixed $text, string $placeholder): string
    {
        return \is_string($text) && 1 === preg_match('/\A[\x20-\x7E]{1,128}\z/', $text) ? $text : $placeholder;
    }
}
