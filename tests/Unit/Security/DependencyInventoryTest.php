<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Security\DependencyInventory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DependencyInventory::class)]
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

        $this->assertSame('acme/shop', $inventory->name);
        $this->assertSame('1.0.0', $inventory->version);
        $this->assertSame('inventoried', $inventory->toolchain);
        $this->assertSame(['vendor/missing'], $inventory->unresolved);
        $this->assertSame([
            ['name' => 'vendor/library', 'version' => '1.2.0', 'scopes' => ['runtime'], 'licenses' => ['MIT', 'Apache-2.0'], 'unidentified' => [], 'unresolved' => []],
            ['name' => 'vendor/closed', 'version' => 'dev-feature/x', 'scopes' => ['runtime', 'toolchain'], 'licenses' => ['MIT'], 'unidentified' => ['proprietary'], 'unresolved' => ['vendor/absent', 'vendor/gone']],
            ['name' => 'Vendor/Tool', 'version' => '2.0.0', 'scopes' => ['development'], 'licenses' => [], 'unidentified' => [], 'unresolved' => []],
        ], $inventory->packages);
    }

    #[Test]
    public function readsEveryToolchainStateAndAnEmptyInventory(): void
    {
        foreach (DependencyInventory::TOOLCHAIN as $state) {
            $inventory = DependencyInventory::fromCycloneDx(self::sbom([], [], $state));
            $this->assertSame($state, $inventory->toolchain);
            $this->assertSame([], $inventory->packages);
        }
    }

    #[Test]
    public function namesAProjectWithoutAPackageNameAfterItsDirectory(): void
    {
        $named = static fn (mixed $name): string => DependencyInventory::fromCycloneDx(self::sbom([], ['group' => null, 'name' => $name]))->name;

        $this->assertSame('my project (copy)', $named('my project (copy)'));
        $this->assertSame('(unnamed project)', $named("pro\u{1b}[31mject"));
        $this->assertSame('(unnamed project)', $named('projeto-ação'));
        $this->assertSame('(unnamed project)', $named(str_repeat('a', 129)));
        $this->assertSame('(unnamed project)', $named(''));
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
            $inventory->packages[0]['unidentified'],
        );
    }

    #[Test]
    public function leavesPropertiesOfOtherNamespacesAlone(): void
    {
        $component = self::component('vendor', 'library', '1.0.0', ['runtime'], []);
        $component['properties'][] = ['name' => 'cdx:composer:package:sourceReference', 'value' => "any text\nat all"];
        $component['properties'][] = ['name' => 'other:scope', 'value' => 'nonsense'];

        $inventory = DependencyInventory::fromCycloneDx(self::sbom([$component]));

        $this->assertSame(['runtime'], $inventory->packages[0]['scopes']);
    }

    #[Test]
    #[DataProvider('unsupportedDocuments')]
    public function refusesADocumentItDoesNotFullyUnderstand(string $bytes): void
    {
        $this->expectException(InvalidArgumentException::class);

        DependencyInventory::fromCycloneDx($bytes);
    }

    /** @return iterable<string, array{string}> */
    public static function unsupportedDocuments(): iterable
    {
        $valid = self::component('vendor', 'library', '1.0.0', ['runtime'], []);
        $with = static fn (array $change): array => array_replace($valid, $change);
        $labelled = static fn (array $properties): array => $with(['properties' => $properties]);
        $document = static fn (array $change): string => json_encode(array_replace(self::document([$valid]), $change), JSON_THROW_ON_ERROR);

        yield 'not JSON' => ['{'];
        yield 'not an object' => ['"CycloneDX"'];
        yield 'nested too deeply' => [str_repeat('[', 40) . str_repeat(']', 40)];
        yield 'over the size limit' => [str_repeat(' ', 16_777_217)];
        yield 'another format' => [$document(['bomFormat' => 'SPDX'])];
        yield 'another specification version' => [$document(['specVersion' => '1.6'])];
        yield 'no metadata' => [$document(['metadata' => null])];
        yield 'no described component' => [$document(['metadata' => ['properties' => [['name' => 'kariricode:devkit:toolchain', 'value' => 'inventoried']]]])];
        yield 'components that are not a list' => [$document(['components' => ['a' => $valid]])];
        yield 'no components' => [$document(['components' => null])];
        yield 'too many components' => [self::sbom(array_map(static fn (int $index): array => self::component('vendor', 'p' . $index, '1.0.0', ['runtime'], []), range(1, 20_001)))];
        yield 'toolchain state missing' => [self::sbom([$valid], [], null)];
        yield 'toolchain state unknown' => [self::sbom([$valid], [], 'partly')];
        yield 'toolchain state given twice' => [$document(['metadata' => ['component' => ['group' => 'acme', 'name' => 'shop', 'version' => '1.0.0'], 'properties' => [
            ['name' => 'kariricode:devkit:toolchain', 'value' => 'inventoried'], ['name' => 'kariricode:devkit:toolchain', 'value' => 'not-inventoried'],
        ]]])];
        yield 'project without a version' => [self::sbom([$valid], ['version' => null])];
        yield 'project name that is not text' => [self::sbom([$valid], ['name' => ['shop']])];

        yield 'component that is not an object' => [self::sbom(['vendor/library'])];
        yield 'component without a scope' => [self::sbom([$labelled([])])];
        yield 'component without properties' => [self::sbom([array_diff_key($valid, ['properties' => true])])];
        yield 'component with an unknown scope' => [self::sbom([$labelled([['name' => 'kariricode:devkit:scope', 'value' => 'production']])])];
        yield 'component with a scope given twice' => [self::sbom([self::component('vendor', 'library', '1.0.0', ['runtime', 'runtime'], [])])];
        yield 'component listed twice' => [self::sbom([$valid, $with(['group' => 'Vendor'])])];
        yield 'component without a name' => [self::sbom([array_diff_key($valid, ['name' => true])])];
        yield 'component name with a separator' => [self::sbom([$with(['name' => 'library/extra'])])];
        yield 'component name with a control character' => [self::sbom([$with(['name' => "library\n"])])];
        yield 'component group that is not text' => [self::sbom([$with(['group' => 7])])];
        yield 'component without a version' => [self::sbom([array_diff_key($valid, ['version' => true])])];
        yield 'component version with a space' => [self::sbom([$with(['version' => '1.0 beta'])])];
        yield 'component version over the limit' => [self::sbom([$with(['version' => str_repeat('1', 129)])])];
        yield 'properties that are not a list' => [self::sbom([$labelled(['scope' => 'runtime'])])];
        yield 'property that is not an object' => [self::sbom([$labelled(['kariricode:devkit:scope=runtime'])])];
        yield 'property without a value' => [self::sbom([$labelled([['name' => 'kariricode:devkit:scope']])])];
        yield 'property value that is not text' => [self::sbom([$labelled([['name' => 'kariricode:devkit:scope', 'value' => true]])])];
        yield 'unresolved requirement with a control character' => [self::sbom([self::component('vendor', 'library', '1.0.0', ['runtime'], [], ["vendor/absent\u{1b}[0m"])])];
        yield 'licenses that are not a list' => [self::sbom([$with(['licenses' => ['license' => ['id' => 'MIT']]])])];
        yield 'license entry without a license' => [self::sbom([$with(['licenses' => [['expression' => 'MIT OR Apache-2.0']]])])];
        yield 'license with an identifier and a name' => [self::sbom([$with(['licenses' => [['license' => ['id' => 'MIT', 'name' => 'MIT License']]]])])];
        yield 'license identifier with a space' => [self::sbom([$with(['licenses' => [['license' => ['id' => 'MIT License']]]])])];
        yield 'license name that is not text' => [self::sbom([$with(['licenses' => [['license' => ['name' => ['MIT']]]]])])];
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
        $component = array_filter(array_replace(['group' => 'acme', 'name' => 'shop', 'version' => '1.0.0'], $project), static fn (mixed $value): bool => null !== $value);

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
