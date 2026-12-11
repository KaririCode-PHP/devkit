<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Core\DocumentationJsonFields;
use KaririCode\Devkit\Core\Specification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(Specification::class)]
#[UsesClass(DocumentationJsonFields::class)]
final class SpecificationTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/kcode_specification_' . uniqid();
    }

    protected function tearDown(): void
    {
        SpecificationFixture::remove($this->directory);
    }

    #[Test]
    public function theBundledManifestMatchesItsPinAndNamesTheSpecificationItCameFrom(): void
    {
        $specification = Specification::bundled();
        $pin = json_decode((string) file_get_contents(Specification::DIRECTORY . '/pin.json'), true, 8, JSON_THROW_ON_ERROR);
        $this->assertIsArray($pin);

        $this->assertSame($pin['manifestSha256'], hash('sha256', $specification->manifest));
        $this->assertSame($pin['repository'] . '@' . substr((string) $pin['revision'], 0, 7), $specification->source());
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $specification->version);
        $this->assertNotSame([], $specification->arfaLevels);
        $this->assertSame(['passed', 'failed', 'incomplete'], array_keys($specification->exitStatus));
    }

    #[Test]
    public function readsTheRulesThatKcodeChecks(): void
    {
        $specification = SpecificationFixture::load($this->directory);

        $this->assertSame('KaririCode-PHP/specification', $specification->repository);
        $this->assertSame(str_repeat('ab', 20), $specification->revision);
        $this->assertSame('KaririCode-PHP/specification@abababa', $specification->source());
        $this->assertSame(['4.4.0', 'release-candidate', '1.3'], [$specification->version, $specification->status, $specification->arfaVersion]);
        $this->assertSame([1 => 'Core', 2 => 'Reactive', 3 => 'Full'], $specification->arfaLevels);
        $this->assertSame('Reactive', $specification->arfaLevel(2));
        $this->assertNull($specification->arfaLevel(4));
        $this->assertSame([1, 2, 3], $specification->asvsLevels);
        $this->assertSame('extra.kariricode', $specification->declarationKey);
        $this->assertSame(['arfa.level', 'asvs.level'], $specification->requiredDeclarations);
        $this->assertSame(['spec'], $specification->recommendedDeclarations);
        $this->assertSame(['max', false, 1, false], [$specification->phpstanLevel, $specification->phpstanBaseline, $specification->psalmErrorLevel, $specification->psalmBaseline]);
        $this->assertSame(['@PER-CS3x0', '@PER-CS3.0'], $specification->csRuleSets);
        $this->assertSame(['failOnRisky', 'failOnWarning', 'failOnNotice', 'failOnDeprecation'], $specification->phpunitFlags);
        $this->assertSame(['passed' => 0, 'failed' => 1, 'incomplete' => 2], $specification->exitStatus);
        $this->assertSame((string) file_get_contents($this->directory . '/manifest.json'), $specification->manifest);
    }

    #[Test]
    public function requiresOnlyThePhpUnitAttributesTheManifestSetsToTrue(): void
    {
        $manifest = SpecificationFixture::manifest();
        $manifest['rules']['qualityGate']['phpunit'] = ['failOnRisky' => true, 'failOnWarning' => false, 'failOnDeprecation' => true];

        $this->assertSame(['failOnRisky', 'failOnDeprecation'], SpecificationFixture::load($this->directory, $manifest)->phpunitFlags);
    }

    #[Test]
    public function refusesAManifestThatDiffersFromItsPin(): void
    {
        SpecificationFixture::write($this->directory, SpecificationFixture::manifest(), str_repeat('0', 64));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The bundled specification manifest does not match the SHA-256 of its pin.');
        Specification::load($this->directory);
    }

    #[Test]
    public function refusesAMissingPinOrManifest(): void
    {
        SpecificationFixture::write($this->directory, SpecificationFixture::manifest());
        unlink($this->directory . '/manifest.json');

        $this->expectExceptionMessage('The bundled specification is missing manifest.json.');
        Specification::load($this->directory);
    }

    #[Test]
    public function refusesAPinThatIsNotAJsonObject(): void
    {
        SpecificationFixture::write($this->directory, SpecificationFixture::manifest());
        file_put_contents($this->directory . '/pin.json', '["not", "an", "object"]');

        $this->expectExceptionMessage('The bundled specification has no valid pin.json.');
        Specification::load($this->directory);
    }

    #[Test]
    public function refusesAManifestThatIsNotJson(): void
    {
        mkdir($this->directory, 0o700, true);
        file_put_contents($this->directory . '/manifest.json', '{');
        file_put_contents($this->directory . '/pin.json', json_encode(['manifestSha256' => hash('sha256', '{')], JSON_THROW_ON_ERROR));

        $this->expectExceptionMessage('The bundled specification manifest.json is not valid JSON.');
        Specification::load($this->directory);
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $change */
    #[Test]
    #[DataProvider('brokenRules')]
    public function refusesAManifestWithoutARuleItReads(callable $change, string $field): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The bundled specification has no valid ' . $field . '.');

        SpecificationFixture::load($this->directory, $change(SpecificationFixture::manifest()));
    }

    /** @return iterable<string, array{callable(array<string, mixed>): array<string, mixed>, string}> */
    public static function brokenRules(): iterable
    {
        yield 'no specifications' => [static fn (array $m): array => array_diff_key($m, ['specifications' => true]), 'specifications'];
        yield 'specifications as a list' => [static function (array $m): array {
            $m['specifications'] = [1, 2];

            return $m;
        }, 'specifications'];
        yield 'a version that is not a string' => [static function (array $m): array {
            $m['specifications']['kariricode']['version'] = 4.4;

            return $m;
        }, 'specifications.kariricode.version'];
        yield 'no ARFA levels' => [static function (array $m): array {
            $m['rules']['arfaLevels'] = [];

            return $m;
        }, 'rules.arfaLevels'];
        yield 'an ARFA level without a name' => [static function (array $m): array {
            $m['rules']['arfaLevels'] = [['level' => 1]];

            return $m;
        }, 'rules.arfaLevels'];
        yield 'an ASVS level that is not a number' => [static function (array $m): array {
            $m['rules']['security']['asvsLevels'] = [1, '2'];

            return $m;
        }, 'rules.security.asvsLevels'];
        yield 'a declaration path that is not a string' => [static function (array $m): array {
            $m['rules']['declarations']['required'] = ['arfa.level', 2];

            return $m;
        }, 'rules.declarations.required'];
        yield 'a baseline rule that is not a boolean' => [static function (array $m): array {
            $m['rules']['qualityGate']['phpstan']['baseline'] = 'no';

            return $m;
        }, 'rules.qualityGate.phpstan.baseline'];
        yield 'no Psalm level' => [static function (array $m): array {
            unset($m['rules']['qualityGate']['psalm']['errorLevel']);

            return $m;
        }, 'rules.qualityGate.psalm.errorLevel'];
        yield 'an accepted alias that is not a string' => [static function (array $m): array {
            $m['rules']['qualityGate']['phpCsFixer']['acceptedAliases'] = [3];

            return $m;
        }, 'rules.qualityGate.phpCsFixer.acceptedAliases'];
        yield 'a PHPUnit attribute that is not a boolean' => [static function (array $m): array {
            $m['rules']['qualityGate']['phpunit']['failOnRisky'] = 'true';

            return $m;
        }, 'rules.qualityGate.phpunit'];
        yield 'no exit status for incomplete' => [static function (array $m): array {
            unset($m['rules']['security']['exitStatus']['incomplete']);

            return $m;
        }, 'rules.security.exitStatus.incomplete'];
    }
}
