<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use const INF;

use KaririCode\Devkit\Core\DocumentationJsonFields;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Core\SpecificationDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpecificationDeclarations::class)]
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
        $this->assertSame([
            ['check' => 'extra.kariricode.arfa.level', 'status' => 'passed', 'message' => 'ARFA 1.3, level 1 (Core)'],
            ['check' => 'extra.kariricode.asvs.level', 'status' => 'passed', 'message' => 'ASVS level 2'],
            ['check' => 'extra.kariricode.spec', 'status' => 'passed', 'message' => 'verified against the specification 4.4.0'],
        ], $this->check(['arfa' => ['version' => '1.3', 'level' => 1], 'asvs' => ['version' => '5.0', 'level' => 2], 'spec' => '4.4.0', 'error-code-range' => 'PS 9500-9999']));
    }

    #[Test]
    public function failsWhatIsRequiredAndWarnsOfWhatIsRecommended(): void
    {
        $missing = [
            ['check' => 'extra.kariricode.arfa.level', 'status' => 'failed', 'message' => 'not declared; the specification requires it'],
            ['check' => 'extra.kariricode.asvs.level', 'status' => 'failed', 'message' => 'not declared; the specification requires it'],
            ['check' => 'extra.kariricode.spec', 'status' => 'warning', 'message' => 'not declared; the specification recommends it'],
        ];

        $this->assertSame($missing, $this->checkComposer(['name' => 'kariricode/demo']));
        $this->assertSame($missing, $this->checkComposer(['extra' => 'kariricode']));
        $this->assertSame($missing, $this->checkComposer(['extra' => ['kariricode' => ['arfa' => [], 'asvs' => [2]]]]));
    }

    #[Test]
    public function failsADeclarationLeftBesideTheKeyWhereNothingReadsIt(): void
    {
        $result = $this->checkComposer(['extra' => ['arfa' => ['version' => '1.3', 'level' => 1], 'kariricode' => ['arfa' => ['version' => '1.3', 'level' => 1], 'asvs' => ['level' => 1]]]]);

        $this->assertSame(['check' => 'extra.kariricode.arfa.level', 'status' => 'failed', 'message' => 'arfa is declared beside extra.kariricode, where nothing reads it; declare it under that key only'], $result[0]);
        $this->assertSame('passed', $result[1]['status']);
    }

    #[Test]
    #[DataProvider('arfaDeclarations')]
    public function checksTheArfaLevelAndVersion(mixed $arfa, string $status, string $message): void
    {
        $this->assertSame(['check' => 'extra.kariricode.arfa.level', 'status' => $status, 'message' => $message], $this->check(['arfa' => $arfa])[0]);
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
        $this->assertSame(
            ['check' => 'extra.kariricode.asvs.level', 'status' => 'failed', 'message' => '4 is not an ASVS level: 1, 2, 3'],
            $this->check(['asvs' => ['level' => 4]])[1],
        );
    }

    #[Test]
    #[DataProvider('versions')]
    public function comparesTheDeclaredVersionOfTheSpecification(mixed $spec, string $message): void
    {
        $this->assertSame(['check' => 'extra.kariricode.spec', 'status' => 'warning', 'message' => $message], $this->check(['spec' => $spec])[2]);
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

        $this->assertSame(
            [['check' => 'extra.kariricode.owner.team', 'status' => 'passed', 'message' => 'declared']],
            $declarations->check(['extra' => ['kariricode' => ['owner' => ['team' => 'platform']]]]),
        );
        $this->assertSame('failed', $declarations->check(['extra' => ['kariricode' => ['owner' => []]]])[0]['status']);
    }

    /**
     * @param array<array-key, mixed> $declarations What the project declares under extra.kariricode
     *
     * @return list<array{check: string, status: string, message: string}>
     */
    private function check(array $declarations): array
    {
        return $this->checkComposer(['extra' => ['kariricode' => $declarations]]);
    }

    /**
     * @param array<array-key, mixed> $composer
     *
     * @return list<array{check: string, status: string, message: string}>
     */
    private function checkComposer(array $composer): array
    {
        return new SpecificationDeclarations(SpecificationFixture::load($this->directory))->check($composer);
    }
}
