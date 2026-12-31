<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use const INF;

use KaririCode\Devkit\Core\DocumentationJsonFields;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Core\SpecificationDeclarations;
use KaririCode\Devkit\Core\SpecificationResult;
use KaririCode\Devkit\Core\SpecificationStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpecificationDeclarations::class)]
#[CoversClass(SpecificationResult::class)]
#[UsesClass(Specification::class)]
#[UsesClass(DocumentationJsonFields::class)]
final class SpecificationDeclarationsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/kcode_declarations_' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        SpecificationFixture::remove($this->directory);
    }

    #[Test]
    public function passesTheDeclarationsOfSection4(): void
    {
        $this->assertEquals([
            SpecificationResult::passed('extra.kariricode.arfa.level', 'ARFA 1.3, level 1 (Core)'),
            SpecificationResult::passed('extra.kariricode.asvs.level', 'ASVS level 2'),
            SpecificationResult::passed('extra.kariricode.spec', 'verified against the specification 4.4.0'),
        ], $this->check(['arfa' => ['version' => '1.3', 'level' => 1], 'asvs' => ['version' => '5.0', 'level' => 2], 'spec' => '4.4.0', 'error-code-range' => 'PS 9500-9999']));
    }

    #[Test]
    public function failsWhatIsRequiredAndWarnsOfWhatIsRecommended(): void
    {
        $missing = [
            SpecificationResult::failed('extra.kariricode.arfa.level', 'not declared; the specification requires it'),
            SpecificationResult::failed('extra.kariricode.asvs.level', 'not declared; the specification requires it'),
            SpecificationResult::warning('extra.kariricode.spec', 'not declared; the specification recommends it'),
        ];

        $this->assertEquals($missing, $this->checkComposer(['name' => 'kariricode/demo']));
        $this->assertEquals($missing, $this->checkComposer(['extra' => 'kariricode']));
        $this->assertEquals($missing, $this->checkComposer(['extra' => ['kariricode' => ['arfa' => [], 'asvs' => [2]]]]));
    }

    #[Test]
    public function failsADeclarationLeftBesideTheKeyWhereNothingReadsIt(): void
    {
        $result = $this->checkComposer(['extra' => ['arfa' => ['version' => '1.3', 'level' => 1], 'kariricode' => ['arfa' => ['version' => '1.3', 'level' => 1], 'asvs' => ['level' => 1]]]]);

        $this->assertEquals(SpecificationResult::failed('extra.kariricode.arfa.level', 'arfa is declared beside extra.kariricode, where nothing reads it; declare it under that key only'), $result[0]);
        $this->assertSame(SpecificationStatus::Passed, $result[1]->status);
    }

    #[Test]
    #[DataProvider('arfaDeclarations')]
    public function checksTheArfaLevelAndVersion(mixed $arfa, string $status, string $message): void
    {
        $result = $this->check(['arfa' => $arfa])[0];

        $this->assertSame(['extra.kariricode.arfa.level', $status, $message], [$result->check, $result->status->value, $result->message]);
    }

    /** @return iterable<string, array{mixed, string, string}> */
    public static function arfaDeclarations(): iterable
    {
        yield 'level 3' => [['version' => '1.3', 'level' => 3], 'passed', 'ARFA 1.3, level 3 (Full)'];
        yield 'a level ARFA 1.3 does not define' => [['version' => '1.3', 'level' => 4], 'failed', '4 is not a level of ARFA 1.3: 1 (Core), 2 (Reactive), 3 (Full)'];
        yield 'a level written as a string' => [['version' => '1.3', 'level' => '1'], 'failed', '"1" is not a level of ARFA 1.3: 1 (Core), 2 (Reactive), 3 (Full)'];
        yield 'a number out of range' => [['version' => '1.3', 'level' => INF], 'failed', 'a number out of range is not a level of ARFA 1.3: 1 (Core), 2 (Reactive), 3 (Full)'];
        yield 'no version' => [['level' => 2], 'warning', 'level 2 (Reactive), read as ARFA 1.3: arfa.version is not declared'];
        yield 'another version of ARFA' => [['version' => '1.2', 'level' => 1], 'failed', 'arfa.version is "1.2"; the specification 4.4.0 builds on ARFA 1.3'];
    }

    #[Test]
    public function checksTheAsvsLevel(): void
    {
        $this->assertEquals(
            SpecificationResult::failed('extra.kariricode.asvs.level', '4 is not an ASVS level: 1, 2, 3'),
            $this->check(['asvs' => ['level' => 4]])[1],
        );
    }

    #[Test]
    #[DataProvider('versions')]
    public function comparesTheDeclaredVersionOfTheSpecification(mixed $spec, string $message): void
    {
        $this->assertEquals(SpecificationResult::warning('extra.kariricode.spec', $message), $this->check(['spec' => $spec])[2]);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function versions(): iterable
    {
        yield 'an earlier version' => ['4.3.3', 'verified against the specification 4.3.3; kcode checks against 4.4.0'];
        yield 'a major and minor version' => ['4.4', 'verified against the specification 4.4; kcode checks against 4.4.0'];
        yield 'a tag name' => ['v4.4.0', '"v4.4.0" is not a version of the specification'];
        yield 'a number' => [4.4, '4.4 is not a version of the specification'];
    }

    #[Test]
    public function onlyRequiresThePresenceOfAPathItHasNoRuleFor(): void
    {
        $manifest = SpecificationFixture::manifest();
        $manifest['rules']['declarations'] = ['composerKey' => 'extra.kariricode', 'required' => ['owner.team'], 'recommended' => []];
        $declarations = new SpecificationDeclarations(SpecificationFixture::load($this->directory, $manifest));

        $this->assertEquals(
            [SpecificationResult::passed('extra.kariricode.owner.team', 'declared')],
            $declarations->check(['extra' => ['kariricode' => ['owner' => ['team' => 'platform']]]]),
        );
        $this->assertSame(SpecificationStatus::Failed, $declarations->check(['extra' => ['kariricode' => ['owner' => []]]])[0]->status);
    }

    /**
     * @param array<array-key, mixed> $declarations What the project declares under extra.kariricode
     *
     * @return list<SpecificationResult>
     */
    private function check(array $declarations): array
    {
        return $this->checkComposer(['extra' => ['kariricode' => $declarations]]);
    }

    /**
     * @param array<array-key, mixed> $composer
     *
     * @return list<SpecificationResult>
     */
    private function checkComposer(array $composer): array
    {
        return new SpecificationDeclarations(SpecificationFixture::load($this->directory))->check($composer);
    }
}
