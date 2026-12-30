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
    /** The largest SBOM that is read: 16 MiB. */
    public const int MAX_BYTES = 16_777_216;

    /** The document that `kcode sbom` writes. */
    private const string FORMAT = 'CycloneDX';
    private const string FORMAT_VERSION = '1.5';

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 32;

    private const int MAX_PACKAGES = 20_000;
    private const int MAX_PROPERTIES = 1_000;
    private const int MAX_LICENSES = 64;

    /** The namespace of the properties `kcode sbom` writes. */
    private const string PROPERTY_PREFIX = 'kariricode:devkit:';

    private const string SEGMENT = '/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,99}\z/';
    private const string TEXT = '/\A[\x21-\x7E]{1,128}\z/';

    /**
     * @param PackageVersion $subject The project the SBOM describes
     * @param list<string> $unresolved Requirements of the project itself that no locked package satisfies
     * @param list<InventoriedPackage> $packages
     */
    private function __construct(
        public PackageVersion $subject,
        public ToolchainInventory $toolchain,
        public array $unresolved,
        public array $packages,
    ) {}

    public static function fromCycloneDx(string $bytes): self
    {
        $document = self::decode($bytes);
        $metadata = Decoded::array($document['metadata'] ?? null);
        $root = Decoded::array($metadata['component'] ?? null) ?? throw InvalidDependencyInventoryException::unsupportedDocument();
        $components = self::components($document['components'] ?? null);
        $toolchain = self::toolchain(self::properties($metadata['properties'] ?? null));
        $subject = self::subject($root);
        $packages = self::packages($components);

        return new self($subject, $toolchain, self::properties($root['properties'] ?? null)['unresolvedRequirement'] ?? [], $packages);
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
            $document = json_decode($bytes, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException $failure) {
            throw InvalidDependencyInventoryException::invalidJson($failure);
        }
        if (! \is_array($document) || self::FORMAT !== ($document['bomFormat'] ?? null) || self::FORMAT_VERSION !== ($document['specVersion'] ?? null)) {
            throw InvalidDependencyInventoryException::unsupportedDocument();
        }

        return $document;
    }

    /** @return list<mixed> The components the SBOM lists, not read yet, once they are within the limit */
    private static function components(mixed $components): array
    {
        return \is_array($components) && array_is_list($components) && \count($components) <= self::MAX_PACKAGES
            ? $components
            : throw InvalidDependencyInventoryException::unsupportedDocument();
    }

    /**
     * The state of the toolchain, which the properties of the SBOM must give once.
     * @param array<string, list<string>> $properties
     */
    private static function toolchain(array $properties): ToolchainInventory
    {
        $declared = $properties['toolchain'] ?? [];

        return (1 === \count($declared) ? ToolchainInventory::tryFrom($declared[0]) : null) ?? throw InvalidDependencyInventoryException::missingToolchainState();
    }

    /**
     * The project the SBOM describes. One without a package name is called after its directory, and the name of a
     * directory does not have to be a package name.
     * @param array<array-key, mixed> $root
     */
    private static function subject(array $root): PackageVersion
    {
        if (isset($root['group'])) {
            return self::identity($root);
        }
        $directory = self::identity(['name' => 'project'] + $root);

        return new PackageVersion(self::printable($root['name'] ?? null, '(unnamed project)'), $directory->version);
    }

    /**
     * @param list<mixed> $components
     * @return list<InventoriedPackage>
     */
    private static function packages(array $components): array
    {
        $packages = [];
        $seen = [];
        foreach (array_keys($components) as $position) {
            $component = Decoded::array($components[$position]) ?? throw InvalidDependencyInventoryException::invalidComponent();
            $properties = self::properties($component['properties'] ?? null);
            $identity = self::identity($component);
            $scopes = self::scopes($properties['scope'] ?? []);
            $key = strtolower($identity->name) . '@' . $identity->version;
            if (isset($seen[$key])) {
                throw InvalidDependencyInventoryException::invalidComponentScope();
            }
            $seen[$key] = true;
            $packages[] = new InventoriedPackage($identity, $scopes, self::licenses($component['licenses'] ?? []), $properties['unresolvedRequirement'] ?? []);
        }
        self::oneVersionPerLock($packages);

        return $packages;
    }

    /**
     * A lock resolves one version of a package: runtime and development come from the project lock, toolchain from
     * its own. An SBOM that lists one name at two versions in the same lock was not written from locks, and the
     * findings of an audit, which name packages and not versions, could not be told apart between the two.
     * @param list<InventoriedPackage> $packages
     */
    private static function oneVersionPerLock(array $packages): void
    {
        $locked = [];
        foreach ($packages as $package) {
            $name = strtolower($package->identity->name);
            // One provider audits each lock, so its id stands for the lock.
            foreach ($package->audits() as $audit) {
                if (isset($locked[$audit][$name])) {
                    throw InvalidDependencyInventoryException::conflictingLockVersions();
                }
                $locked[$audit][$name] = true;
            }
        }
    }

    /**
     * The scopes of a component: at least one, each of them supported and named once.
     * @param list<string> $declared
     * @return list<DependencyScope>
     */
    private static function scopes(array $declared): array
    {
        if ([] === $declared || \count($declared) !== \count(array_unique($declared))) {
            throw InvalidDependencyInventoryException::invalidComponentScope();
        }

        return array_map(static fn(string $scope): DependencyScope => DependencyScope::tryFrom($scope) ?? throw InvalidDependencyInventoryException::invalidComponentScope(), $declared);
    }

    /** @param array<array-key, mixed> $component */
    private static function identity(array $component): PackageVersion
    {
        $name = self::name($component['group'] ?? null, $component['name'] ?? null);
        $version = $component['version'] ?? null;
        if (null === $name || ! \is_string($version) || 1 !== preg_match(self::TEXT, $version)) {
            throw InvalidDependencyInventoryException::invalidComponentIdentity();
        }

        return new PackageVersion($name, $version);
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
        if (! \is_array($properties) || ! array_is_list($properties) || \count($properties) > self::MAX_PROPERTIES) {
            throw InvalidDependencyInventoryMetadataException::invalidProperties();
        }
        $values = [];
        foreach (array_keys($properties) as $position) {
            $name = self::member($properties[$position], 'name');
            $value = self::member($properties[$position], 'value');
            if (str_starts_with($name, self::PROPERTY_PREFIX)) {
                if (1 !== preg_match(self::TEXT, $value)) {
                    throw InvalidDependencyInventoryMetadataException::invalidPropertyValue();
                }
                $values[substr($name, \strlen(self::PROPERTY_PREFIX))][] = $value;
            }
        }

        return $values;
    }

    /** The name or the value of a property: both have to be text. */
    private static function member(mixed $property, string $name): string
    {
        return Decoded::string(Decoded::array($property)[$name] ?? null) ?? throw InvalidDependencyInventoryMetadataException::invalidProperty();
    }

    /** A license text comes from the package that declares it, so only short printable text is repeated. */
    private static function licenses(mixed $entries): DeclaredLicenses
    {
        if (! \is_array($entries) || ! array_is_list($entries) || \count($entries) > self::MAX_LICENSES) {
            throw InvalidDependencyInventoryMetadataException::invalidLicenseList();
        }
        $identified = [];
        $unidentified = [];
        foreach (array_keys($entries) as $position) {
            $license = Decoded::array(Decoded::array($entries[$position])['license'] ?? null);
            $identifier = self::identifier($license['id'] ?? null, $license['name'] ?? null);
            if (null === $identifier) {
                $unidentified[] = self::printable($license['name'] ?? null, '(license text not shown)');
            } else {
                $identified[] = $identifier;
            }
        }

        return new DeclaredLicenses($identified, $unidentified);
    }

    /** The SPDX identifier of a license; null when the license is given by a name instead. It has one of them, never both. */
    private static function identifier(mixed $id, mixed $name): ?string
    {
        return match (true) {
            \is_string($id) && null === $name && 1 === preg_match('/\A[A-Za-z0-9.+-]{1,64}\z/', $id) => $id,
            \is_string($name) && null === $id => null,
            default => throw InvalidDependencyInventoryMetadataException::invalidLicense(),
        };
    }

    /** Text of the SBOM when it is short printable text, which can be shown as it is; the placeholder otherwise. */
    private static function printable(mixed $text, string $placeholder): string
    {
        return \is_string($text) && 1 === preg_match('/\A[\x20-\x7E]{1,128}\z/', $text) ? $text : $placeholder;
    }
}
