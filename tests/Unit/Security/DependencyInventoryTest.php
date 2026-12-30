<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\InvalidDependencyInventoryException;
use KaririCode\Devkit\Exception\InvalidDependencyInventoryMetadataException;
use KaririCode\Devkit\Security\DeclaredLicenses;
use KaririCode\Devkit\Security\DependencyInventory;
use KaririCode\Devkit\Security\DependencyScope;
use KaririCode\Devkit\Security\InventoriedPackage;
use KaririCode\Devkit\Security\PackageVersion;
use KaririCode\Devkit\Security\ToolchainInventory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DependencyInventory::class)]
#[CoversClass(InvalidDependencyInventoryException::class)]
#[CoversClass(InvalidDependencyInventoryMetadataException::class)]
#[CoversClass(DeclaredLicenses::class)]
#[CoversClass(DependencyScope::class)]
#[CoversClass(InventoriedPackage::class)]
#[CoversClass(PackageVersion::class)]
#[CoversClass(ToolchainInventory::class)]
final class DependencyInventoryTest extends TestCase
{
    #[Test]
    public function readsThePackagesScopesLicensesAndUnresolvedRequirementsOfAnSbom(): void
    {
        $inventory = DependencyInventory::fromCycloneDx(self::sbom([
            self::component('vendor', 'library', '1.2.0', ['runtime'], [['license' => ['id' => 'MIT']], ['license' => ['id' => 'Apache-2.0']]]),
            self::component('vendor', 'closed', 'dev-feature/x', ['runtime', 'toolchain'], [['license' => ['name' => 'proprietary']], ['license' => ['id' => 'MIT']]], ['vendor/absent', 'vendor/gone']),
            self::component('Vendor', 'Tool', '2.0.0', ['development'], null),
        ], ['properties' => [
            ['name' => 'kariricode:devkit:unresolvedRequirement', 'value' => 'vendor/missing'],
        ]]));

        $this->assertEquals(new PackageVersion('acme/shop', '1.0.0'), $inventory->subject);
        $this->assertSame(ToolchainInventory::Inventoried, $inventory->toolchain);
        $this->assertSame(['vendor/missing'], $inventory->unresolved);
        $this->assertEquals([
            new InventoriedPackage(new PackageVersion('vendor/library', '1.2.0'), [DependencyScope::Runtime], new DeclaredLicenses(['MIT', 'Apache-2.0'], []), []),
            new InventoriedPackage(
                new PackageVersion('vendor/closed', 'dev-feature/x'),
                [DependencyScope::Runtime, DependencyScope::Toolchain],
                new DeclaredLicenses(['MIT'], ['proprietary']),
                ['vendor/absent', 'vendor/gone'],
            ),
            new InventoriedPackage(new PackageVersion('Vendor/Tool', '2.0.0'), [DependencyScope::Development], new DeclaredLicenses([], []), []),
        ], $inventory->packages);
    }

    #[Test]
    public function readsOneNameAtAVersionInEachLock(): void
    {
        $inventory = DependencyInventory::fromCycloneDx(self::sbom([
            self::component('vendor', 'library', '1.0.0', ['runtime', 'development'], []),
            self::component('Vendor', 'Library', '2.0.0', ['toolchain'], []),
        ]));

        $this->assertEquals([
            new InventoriedPackage(new PackageVersion('vendor/library', '1.0.0'), [DependencyScope::Runtime, DependencyScope::Development], new DeclaredLicenses([], []), []),
            new InventoriedPackage(new PackageVersion('Vendor/Library', '2.0.0'), [DependencyScope::Toolchain], new DeclaredLicenses([], []), []),
        ], $inventory->packages);
    }

    #[Test]
    public function readsEveryToolchainStateAndAnEmptyInventory(): void
    {
        // The three states are the ones the SBOM script writes.
        $states = ['inventoried' => 'inventoried', 'inventoried-without-manifest' => 'inventoried without manifest', 'not-inventoried' => 'not inventoried'];
        $this->assertSame(array_keys($states), array_column(ToolchainInventory::cases(), 'value'));
        foreach ($states as $state => $label) {
            $inventory = DependencyInventory::fromCycloneDx(self::sbom([], [], $state));
            $this->assertSame($state, $inventory->toolchain->value);
            $this->assertSame($label, $inventory->toolchain->label());
            $this->assertSame([], $inventory->packages);
        }
    }

    #[Test]
    public function namesAProjectWithoutAPackageNameAfterItsDirectory(): void
    {
        $named = static fn(mixed $name): string => DependencyInventory::fromCycloneDx(self::sbom([], ['group' => null, 'name' => $name]))->subject->name;

        $this->assertSame('my project (copy)', $named('my project (copy)'));
        $this->assertSame('(unnamed project)', $named("pro\u{1b}[31mject"));
        $this->assertSame('(unnamed project)', $named('projeto-ação'));
        $this->assertSame('(unnamed project)', $named(str_repeat('a', 129)));
        $this->assertSame('(unnamed project)', $named(''));
        $this->assertSame('(unnamed project)', $named(['shop']));
        $this->assertSame('(unnamed project)', $named(7));
        $this->assertSame('(unnamed project)', $named(null));
    }

    #[Test]
    public function readsTheMostPropertiesAndLicensesItAcceptsAndFieldsSetToNull(): void
    {
        $component = self::component('vendor', 'library', '1.0.0', ['runtime'], [
            ...array_fill(0, 62, ['license' => ['id' => 'MIT']]),
            ['license' => ['id' => 'Apache-2.0', 'name' => null]],
            ['license' => ['id' => null, 'name' => 'Custom']],
        ]);
        $component['properties'] = [...$component['properties'], ...array_fill(0, 999, ['name' => 'other:property', 'value' => 'any'])];
        $document = self::document([$component]);
        $document['metadata']['component']['properties'] = null;
        $inventory = DependencyInventory::fromCycloneDx(json_encode($document, JSON_THROW_ON_ERROR));

        $this->assertSame([], $inventory->unresolved);
        $this->assertSame([DependencyScope::Runtime], $inventory->packages[0]->scopes);
        $this->assertSame([...array_fill(0, 62, 'MIT'), 'Apache-2.0'], $inventory->packages[0]->licenses->identified);
        $this->assertSame(['Custom'], $inventory->packages[0]->licenses->unidentified);
    }

    #[Test]
    public function repeatsOnlyShortPrintableLicenseText(): void
    {
        $inventory = DependencyInventory::fromCycloneDx(self::sbom([
            self::component('vendor', 'library', '1.0.0', ['runtime'], [
                ['license' => ['name' => 'Custom License 1.0 (see LICENSE)']],
                ['license' => ['name' => "MIT\u{1b}[2J"]],
                ['license' => ['name' => str_repeat('x', 129)]],
                ['license' => ['name' => 'Licença própria']],
            ]),
        ]));

        $this->assertSame(
            ['Custom License 1.0 (see LICENSE)', '(license text not shown)', '(license text not shown)', '(license text not shown)'],
            $inventory->packages[0]->licenses->unidentified,
        );
    }

    #[Test]
    public function leavesPropertiesOfOtherNamespacesAlone(): void
    {
        $component = self::component('vendor', 'library', '1.0.0', ['runtime'], []);
        $component['properties'][] = ['name' => 'cdx:composer:package:sourceReference', 'value' => "any text\nat all"];
        $component['properties'][] = ['name' => 'other:scope', 'value' => 'nonsense'];

        $inventory = DependencyInventory::fromCycloneDx(self::sbom([$component]));

        $this->assertSame([DependencyScope::Runtime], $inventory->packages[0]->scopes);
    }

    #[Test]
    #[DataProvider('unsupportedDocuments')]
    public function refusesADocumentItDoesNotFullyUnderstand(string $bytes, string $message): void
    {
        try {
            DependencyInventory::fromCycloneDx($bytes);
            $this->fail('The document was read.');
        } catch (InvalidArgumentException $exception) {
            $this->assertInstanceOf(Runtime::class, $exception);
            if ($exception instanceof InvalidDependencyInventoryMetadataException) {
                $this->assertSame(9806, $exception->getCode());
            } else {
                $this->assertInstanceOf(InvalidDependencyInventoryException::class, $exception);
                $this->assertSame(9802, $exception->getCode());
            }
            $this->assertSame($message, $exception->getMessage());
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function unsupportedDocuments(): iterable
    {
        $valid = self::component('vendor', 'library', '1.0.0', ['runtime'], []);
        $with = static fn(array $change): array => array_replace($valid, $change);
        $labelled = static fn(array $properties): array => $with(['properties' => $properties]);
        $document = static fn(array $change): string => json_encode(array_replace(self::document([$valid]), $change), JSON_THROW_ON_ERROR);
        $untold = static fn(array $change): string => json_encode(array_replace(self::document([$valid], [], null), $change), JSON_THROW_ON_ERROR);
        $stated = static fn(mixed $properties): string => $document(['metadata' => ['component' => ['group' => 'acme', 'name' => 'shop', 'version' => '1.0.0'], 'properties' => $properties]]);
        $scope = ['name' => 'kariricode:devkit:scope', 'value' => 'runtime'];
        $format = 'Not a CycloneDX 1.5 SBOM of kcode sbom.';
        $toolchain = 'The SBOM does not state whether the toolchain was inventoried.';
        $identity = 'An SBOM component has no usable name or version.';
        $scoped = 'An SBOM component has no supported scope or is listed twice.';
        $license = 'Invalid SBOM license.';

        yield 'not JSON' => ['{', 'Invalid SBOM JSON.'];
        yield 'not an object' => ['"CycloneDX"', $format];
        yield 'nested too deeply' => [str_repeat('[', 40) . str_repeat(']', 40), 'Invalid SBOM JSON.'];
        yield 'over the size limit' => [str_repeat(' ', 16_777_217), 'SBOM exceeds size limit.'];
        yield 'another format' => [$document(['bomFormat' => 'SPDX']), $format];
        yield 'another format without a toolchain state' => [$untold(['bomFormat' => 'SPDX']), $format];
        yield 'another specification version' => [$document(['specVersion' => '1.6']), $format];
        yield 'no metadata' => [$document(['metadata' => null]), $format];
        yield 'metadata that is not an object' => [$document(['metadata' => 'acme/shop']), $format];
        yield 'no described component' => [$document(['metadata' => ['properties' => [['name' => 'kariricode:devkit:toolchain', 'value' => 'inventoried']]]]), $format];
        yield 'components that are not a list' => [$document(['components' => ['a' => $valid]]), $format];
        yield 'components that are not a list, without a toolchain state' => [$untold(['components' => ['a' => $valid]]), $format];
        yield 'no components' => [$document(['components' => null]), $format];
        yield 'too many components' => [self::sbom(array_map(static fn(int $index): array => self::component('vendor', 'p' . $index, '1.0.0', ['runtime'], []), range(1, 20_001))), $format];
        yield 'toolchain state missing' => [self::sbom([$valid], [], null), $toolchain];
        yield 'toolchain state unknown' => [self::sbom([$valid], [], 'partly'), $toolchain];
        yield 'toolchain state given twice' => [$stated([
            ['name' => 'kariricode:devkit:toolchain', 'value' => 'inventoried'], ['name' => 'kariricode:devkit:toolchain', 'value' => 'not-inventoried'],
        ]), $toolchain];
        yield 'document properties set to null' => [$stated(null), $toolchain];
        yield 'document properties that are not a list' => [$stated('toolchain=inventoried'), 'Invalid SBOM properties.'];
        yield 'document property that is not an object before the toolchain state' => [$stated(['inventoried', ['name' => 'kariricode:devkit:toolchain', 'value' => 'inventoried']]), 'Invalid SBOM property.'];
        yield 'toolchain state with a control character' => [$stated([['name' => 'kariricode:devkit:toolchain', 'value' => "inventoried\n"]]), 'Invalid SBOM property value.'];
        yield 'project without a version' => [self::sbom([$valid], ['version' => null]), $identity];
        yield 'project without a version or a toolchain state' => [self::sbom([$valid], ['version' => null], null), $toolchain];
        yield 'project without a group or a version' => [self::sbom([$valid], ['group' => null, 'version' => null]), $identity];
        yield 'project name that is not text' => [self::sbom([$valid], ['name' => ['shop']]), $identity];
        yield 'project group that is not text' => [self::sbom([$valid], ['group' => 7]), $identity];
        yield 'project without a version before a component that is not an object' => [self::sbom(['vendor/library'], ['version' => null]), $identity];
        yield 'project properties that are not a list' => [self::sbom([$valid], ['properties' => 'vendor/missing']), 'Invalid SBOM properties.'];
        yield 'project unresolved requirement with a control character' => [self::sbom([$valid], ['properties' => [
            ['name' => 'kariricode:devkit:unresolvedRequirement', 'value' => "vendor/absent\u{1b}[0m"],
        ]]), 'Invalid SBOM property value.'];

        yield 'component that is not an object' => [self::sbom(['vendor/library']), 'Invalid SBOM component.'];
        yield 'component that is not an object before project properties that are not a list' => [self::sbom(['vendor/library'], ['properties' => 'vendor/missing']), 'Invalid SBOM component.'];
        yield 'component listed twice before project properties that are not a list' => [self::sbom([$valid, $valid], ['properties' => 'vendor/missing']), $scoped];
        yield 'component without a scope' => [self::sbom([$labelled([])]), $scoped];
        yield 'component without properties' => [self::sbom([array_diff_key($valid, ['properties' => true])]), $scoped];
        yield 'component properties set to null' => [self::sbom([$with(['properties' => null])]), $scoped];
        yield 'component with an unknown scope' => [self::sbom([$labelled([['name' => 'kariricode:devkit:scope', 'value' => 'production']])]), $scoped];
        yield 'component with a scope given twice' => [self::sbom([self::component('vendor', 'library', '1.0.0', ['runtime', 'runtime'], [])]), $scoped];
        yield 'component listed twice' => [self::sbom([$valid, $with(['group' => 'Vendor'])]), $scoped];
        yield 'component without a name' => [self::sbom([array_diff_key($valid, ['name' => true])]), $identity];
        yield 'component without a name or a scope' => [self::sbom([array_diff_key($labelled([]), ['name' => true])]), $identity];
        yield 'component name with a separator' => [self::sbom([$with(['name' => 'library/extra'])]), $identity];
        yield 'component name with a control character' => [self::sbom([$with(['name' => "library\n"])]), $identity];
        yield 'component group that is not text' => [self::sbom([$with(['group' => 7])]), $identity];
        yield 'component without a version' => [self::sbom([array_diff_key($valid, ['version' => true])]), $identity];
        yield 'component version with a space' => [self::sbom([$with(['version' => '1.0 beta'])]), $identity];
        yield 'component version over the limit' => [self::sbom([$with(['version' => str_repeat('1', 129)])]), $identity];
        yield 'component with an unknown scope and licenses that are not a list' => [self::sbom([[...$labelled([['name' => 'kariricode:devkit:scope', 'value' => 'production']]), 'licenses' => 'MIT']]), $scoped];
        yield 'component listed twice with licenses that are not a list' => [self::sbom([$valid, $with(['licenses' => 'MIT'])]), $scoped];
        // A lock resolves one version of a package, so the findings of its audit name one of them.
        $twice = 'An SBOM lists one package at two versions in one lock.';
        yield 'one name at two versions in the runtime scope' => [self::sbom([$valid, $with(['version' => '2.0.0'])]), $twice];
        yield 'one name at two versions in the two scopes of the project lock' => [self::sbom([$valid, self::component('vendor', 'library', '2.0.0', ['development'], [])]), $twice];
        yield 'one name at two versions in the toolchain lock, in another case' => [self::sbom([self::component('vendor', 'library', '1.0.0', ['runtime', 'toolchain'], []), self::component('Vendor', 'Library', '2.0.0', ['toolchain'], [])]), $twice];
        yield 'properties that are not a list' => [self::sbom([$labelled(['scope' => 'runtime'])]), 'Invalid SBOM properties.'];
        yield 'properties that are not a list, of a component without a name' => [self::sbom([array_diff_key($labelled(['scope' => 'runtime']), ['name' => true])]), 'Invalid SBOM properties.'];
        yield 'more properties than are read' => [self::sbom([$labelled([...array_fill(0, 1_000, ['name' => 'other:property', 'value' => 'any']), $scope])]), 'Invalid SBOM properties.'];
        yield 'property that is not an object' => [self::sbom([$labelled(['kariricode:devkit:scope=runtime'])]), 'Invalid SBOM property.'];
        yield 'property without a value' => [self::sbom([$labelled([['name' => 'kariricode:devkit:scope']])]), 'Invalid SBOM property.'];
        yield 'property value that is not text' => [self::sbom([$labelled([['name' => 'kariricode:devkit:scope', 'value' => true]])]), 'Invalid SBOM property.'];
        yield 'property of another namespace whose value is not text' => [self::sbom([$labelled([$scope, ['name' => 'other:property', 'value' => 7]])]), 'Invalid SBOM property.'];
        yield 'property name that is not text' => [self::sbom([$labelled([$scope, ['name' => 7, 'value' => 'runtime']])]), 'Invalid SBOM property.'];
        yield 'property value with a control character before a property that is not an object' => [self::sbom([$labelled([['name' => 'kariricode:devkit:scope', 'value' => "runtime\n"], 'x'])]), 'Invalid SBOM property value.'];
        yield 'property that is not an object before a value with a control character' => [self::sbom([$labelled(['x', ['name' => 'kariricode:devkit:scope', 'value' => "runtime\n"]])]), 'Invalid SBOM property.'];
        yield 'unresolved requirement with a control character' => [self::sbom([self::component('vendor', 'library', '1.0.0', ['runtime'], [], ["vendor/absent\u{1b}[0m"])]), 'Invalid SBOM property value.'];
        yield 'unresolved requirement with a control character, of a component without a name' => [self::sbom([array_diff_key(self::component('vendor', 'library', '1.0.0', ['runtime'], [], ["vendor/absent\u{1b}[0m"]), ['name' => true])]), 'Invalid SBOM property value.'];
        yield 'licenses that are not a list' => [self::sbom([$with(['licenses' => ['license' => ['id' => 'MIT']]])]), 'Invalid SBOM license list.'];
        yield 'more licenses than are read' => [self::sbom([$with(['licenses' => array_fill(0, 65, ['license' => ['id' => 'MIT']])])]), 'Invalid SBOM license list.'];
        yield 'license entry without a license' => [self::sbom([$with(['licenses' => [['expression' => 'MIT OR Apache-2.0']]])]), $license];
        yield 'license entry that is not an object' => [self::sbom([$with(['licenses' => ['MIT']])]), $license];
        yield 'license that is not an object' => [self::sbom([$with(['licenses' => [['license' => 'MIT']]])]), $license];
        yield 'license without an identifier or a name' => [self::sbom([$with(['licenses' => [['license' => []]]])]), $license];
        yield 'license with an identifier and a name' => [self::sbom([$with(['licenses' => [['license' => ['id' => 'MIT', 'name' => 'MIT License']]]])]), $license];
        yield 'license identifier with a space' => [self::sbom([$with(['licenses' => [['license' => ['id' => 'MIT License']]]])]), $license];
        yield 'license identifier that is not text' => [self::sbom([$with(['licenses' => [['license' => ['id' => 7]]]])]), $license];
        yield 'license name that is not text' => [self::sbom([$with(['licenses' => [['license' => ['name' => ['MIT']]]]])]), $license];
        yield 'invalid license after an accepted one' => [self::sbom([$with(['licenses' => [['license' => ['id' => 'MIT']], ['license' => ['id' => 'MIT', 'name' => 'MIT']]]])]), $license];
    }

    /**
     * @param list<mixed> $components
     * @param array<string, mixed> $project Changes to the described component
     */
    private static function sbom(array $components = [], array $project = [], ?string $toolchain = 'inventoried'): string
    {
        return json_encode(self::document($components, $project, $toolchain), JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<mixed> $components
     * @param array<string, mixed> $project
     * @return array<string, mixed>
     */
    private static function document(array $components, array $project = [], ?string $toolchain = 'inventoried'): array
    {
        $component = array_filter(array_replace(['group' => 'acme', 'name' => 'shop', 'version' => '1.0.0'], $project), static fn(mixed $value): bool => null !== $value);

        return [
            'bomFormat' => 'CycloneDX',
            'specVersion' => '1.5',
            'metadata' => [
                'component' => $component,
                'properties' => null === $toolchain ? [] : [['name' => 'kariricode:devkit:toolchain', 'value' => $toolchain]],
            ],
            'components' => $components,
        ];
    }

    /**
     * @param list<string> $scopes
     * @param list<array<string, mixed>>|null $licenses
     * @param list<string> $unresolved
     * @return array<string, mixed>
     */
    private static function component(string $group, string $name, string $version, array $scopes, ?array $licenses, array $unresolved = []): array
    {
        $properties = [];
        foreach ($scopes as $scope) {
            $properties[] = ['name' => 'kariricode:devkit:scope', 'value' => $scope];
        }
        foreach ($unresolved as $requirement) {
            $properties[] = ['name' => 'kariricode:devkit:unresolvedRequirement', 'value' => $requirement];
        }
        $component = ['type' => 'library', 'group' => $group, 'name' => $name, 'version' => $version, 'properties' => $properties];

        return null === $licenses ? $component : $component + ['licenses' => $licenses];
    }
}
