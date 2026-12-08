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
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('SBOM exceeds size limit.');
        }

        try {
            $document = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('Invalid SBOM JSON.');
        }
        if (! \is_array($document) || 'CycloneDX' !== ($document['bomFormat'] ?? null) || '1.5' !== ($document['specVersion'] ?? null)
            || ! \is_array($document['metadata'] ?? null) || ! \is_array($document['metadata']['component'] ?? null)
            || ! \is_array($document['components'] ?? null) || ! array_is_list($document['components'])
            || \count($document['components']) > self::MAX_PACKAGES) {
            throw new InvalidArgumentException('Not a CycloneDX 1.5 SBOM of kcode sbom.');
        }
        $toolchain = self::properties($document['metadata']['properties'] ?? null)['toolchain'] ?? [];
        if (1 !== \count($toolchain) || ! \in_array($toolchain[0], self::TOOLCHAIN, true)) {
            throw new InvalidArgumentException('The SBOM does not state whether the toolchain was inventoried.');
        }
        $root = $document['metadata']['component'];
        // A project without a package name is called after its directory, whose name is not a package name.
        $subject = self::identity(isset($root['group']) ? $root : ['name' => 'project'] + $root);
        $directory = \is_string($root['name'] ?? null) && 1 === preg_match('/\A[\x20-\x7E]{1,128}\z/', $root['name']) ? $root['name'] : '(unnamed project)';
        $packages = [];
        $seen = [];
        foreach ($document['components'] as $component) {
            if (! \is_array($component)) {
                throw new InvalidArgumentException('Invalid SBOM component.');
            }
            $properties = self::properties($component['properties'] ?? null);
            $scopes = $properties['scope'] ?? [];
            $package = self::identity($component);
            $key = strtolower($package['name']) . '@' . $package['version'];
            if ([] === $scopes || [] !== array_diff($scopes, self::SCOPES) || \count($scopes) !== \count(array_unique($scopes)) || isset($seen[$key])) {
                throw new InvalidArgumentException('An SBOM component has no supported scope or is listed twice.');
            }
            $seen[$key] = true;
            $packages[] = $package + ['scopes' => $scopes] + self::licenses($component['licenses'] ?? [])
                + ['unresolved' => $properties['unresolvedRequirement'] ?? []];
        }

        return new self(
            isset($root['group']) ? $subject['name'] : $directory,
            $subject['version'],
            $toolchain[0],
            self::properties($root['properties'] ?? null)['unresolvedRequirement'] ?? [],
            $packages,
        );
    }

    /**
     * @param array<array-key, mixed> $component
     * @return array{name: string, version: string}
     */
    private static function identity(array $component): array
    {
        $group = $component['group'] ?? null;
        $name = $component['name'] ?? null;
        $version = $component['version'] ?? null;
        if (! \is_string($name) || 1 !== preg_match(self::SEGMENT, $name) || (null !== $group && (! \is_string($group) || 1 !== preg_match(self::SEGMENT, $group)))
            || ! \is_string($version) || 1 !== preg_match(self::TEXT, $version)) {
            throw new InvalidArgumentException('An SBOM component has no usable name or version.');
        }

        return ['name' => null === $group ? $name : $group . '/' . $name, 'version' => $version];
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
            $name = \is_array($property) ? $property['name'] ?? null : null;
            $value = \is_array($property) ? $property['value'] ?? null : null;
            if (! \is_string($name) || ! \is_string($value)) {
                throw new InvalidArgumentException('Invalid SBOM property.');
            }
            if (str_starts_with($name, 'kariricode:devkit:')) {
                if (1 !== preg_match(self::TEXT, $value)) {
                    throw new InvalidArgumentException('Invalid SBOM property value.');
                }
                $values[substr($name, 18)][] = $value;
            }
        }

        return $values;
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
            $license = \is_array($entry) ? $entry['license'] ?? null : null;
            $id = \is_array($license) ? $license['id'] ?? null : null;
            $name = \is_array($license) ? $license['name'] ?? null : null;
            if (\is_string($id) && null === $name && 1 === preg_match('/\A[A-Za-z0-9.+-]{1,64}\z/', $id)) {
                $licenses[] = $id;
            } elseif (\is_string($name) && null === $id) {
                $unidentified[] = 1 === preg_match('/\A[\x20-\x7E]{1,128}\z/', $name) ? $name : '(license text not shown)';
            } else {
                throw new InvalidArgumentException('Invalid SBOM license.');
            }
        }

        return ['licenses' => $licenses, 'unidentified' => $unidentified];
    }
}
