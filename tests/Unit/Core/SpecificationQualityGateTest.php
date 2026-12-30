<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationJsonFields;
use KaririCode\Devkit\Core\ProjectContext;
use KaririCode\Devkit\Core\RootConfigs;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Core\SpecificationQualityGate;
use KaririCode\Devkit\ValueObject\DockerSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpecificationQualityGate::class)]
#[CoversClass(RootConfigs::class)]
#[UsesClass(Specification::class)]
#[UsesClass(DocumentationJsonFields::class)]
#[UsesClass(ProjectContext::class)]
#[UsesClass(DockerSettings::class)]
final class SpecificationQualityGateTest extends TestCase
{
    private const string PHPSTAN = "parameters:\n    level: max\n    paths:\n        - src\n";
    private const string PSALM = "<?xml version=\"1.0\"?>\n<psalm\n    errorLevel=\"1\"\n    findUnusedBaselineEntry=\"false\"\n>\n</psalm>\n";
    private const string CS_FIXER = "<?php\nreturn (new PhpCsFixer\\Config())->setRules(['@PER-CS3x0' => true]);\n";
    private const string PHPUNIT = "<?xml version=\"1.0\"?>\n<phpunit failOnRisky=\"true\" failOnWarning=\"true\" failOnNotice=\"true\" failOnDeprecation=\"true\">\n</phpunit>\n";

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/kcode_quality_gate_' . bin2hex(random_bytes(8));
        mkdir($this->root . '/specification', 0o700, true);
    }

    protected function tearDown(): void
    {
        SpecificationFixture::remove($this->root);
    }

    #[Test]
    public function passesTheConfigurationThatSection291Asks(): void
    {
        $this->commit(['phpstan.neon' => self::PHPSTAN, 'psalm.xml' => self::PSALM, '.php-cs-fixer.dist.php' => self::CS_FIXER, 'phpunit.xml.dist' => self::PHPUNIT]);

        $this->assertSame([
            ['check' => 'root_configs', 'status' => 'passed', 'message' => 'kcode runs the configuration committed at the root'],
            ['check' => 'phpstan', 'status' => 'passed', 'message' => 'phpstan.neon: level max, no baseline'],
            ['check' => 'psalm', 'status' => 'passed', 'message' => 'psalm.xml: errorLevel 1, no baseline'],
            ['check' => 'php-cs-fixer', 'status' => 'passed', 'message' => '.php-cs-fixer.dist.php enables @PER-CS3x0'],
            ['check' => 'phpunit', 'status' => 'passed', 'message' => 'phpunit.xml.dist sets failOnRisky, failOnWarning, failOnNotice, failOnDeprecation to true'],
        ], $this->check());
    }

    #[Test]
    public function failsAProjectThatCommitsNoConfigurationOrDoesNotRunIt(): void
    {
        $this->assertSame([
            ['check' => 'root_configs', 'status' => 'failed', 'message' => "kcode runs its generated configuration; set 'root_configs' => true in devkit.php"],
            ['check' => 'phpstan', 'status' => 'failed', 'message' => 'no configuration committed at the root: phpstan.neon, phpstan.neon.dist, phpstan.dist.neon'],
            ['check' => 'psalm', 'status' => 'failed', 'message' => 'no configuration committed at the root: psalm.xml, psalm.xml.dist'],
            ['check' => 'php-cs-fixer', 'status' => 'failed', 'message' => 'no configuration committed at the root: .php-cs-fixer.php, .php-cs-fixer.dist.php'],
            ['check' => 'phpunit', 'status' => 'failed', 'message' => 'no configuration committed at the root: phpunit.xml, phpunit.xml.dist'],
        ], $this->check(false));
    }

    #[Test]
    public function readsTheFileEachToolWouldRead(): void
    {
        mkdir($this->root . '/phpstan.neon');
        $this->commit(['phpstan.neon.dist' => "parameters:\n    level: 9\n", 'phpstan.dist.neon' => self::PHPSTAN]);

        $this->assertSame(['phpstan', 'failed', 'phpstan.neon.dist sets level 9 where the specification asks for max'], $this->tool('phpstan'));
    }

    #[Test]
    #[DataProvider('phpstanConfigurations')]
    public function checksTheLevelAndTheBaselineOfPhpStan(string $neon, string $status, string $message): void
    {
        $this->commit(['phpstan.neon' => $neon]);

        $this->assertSame(['phpstan', $status, $message], $this->tool('phpstan'));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function phpstanConfigurations(): iterable
    {
        yield 'a quoted level' => ["parameters:\n    level: 'max' # strictest\n", 'passed', 'phpstan.neon: level max, no baseline'];
        yield 'level 9' => ["parameters:\n    level: 9\n", 'failed', 'phpstan.neon sets level 9 where the specification asks for max'];
        yield 'a baseline' => ["includes:\n    - phpstan-baseline.neon\nparameters:\n    level: max\n", 'failed', 'phpstan.neon includes a baseline, which the specification does not allow'];
        yield 'a baseline and level 8' => ["includes:\n    - 'tools/phpstan-baseline.php'\nparameters:\n    level: 8\n", 'failed', 'phpstan.neon includes a baseline, which the specification does not allow, and sets level 8 where the specification asks for max'];
        yield 'a level in a comment only' => ["parameters:\n    # level: max\n    paths: [src]\n", 'incomplete', 'phpstan.neon sets no level itself, which a file it includes may set'];
        yield 'no level and a baseline' => ["includes:\n    - phpstan-baseline.neon\n", 'incomplete', 'phpstan.neon sets no level itself, which a file it includes may set; it also includes a baseline, which the specification does not allow'];
    }

    #[Test]
    #[DataProvider('psalmConfigurations')]
    public function checksTheErrorLevelAndTheBaselineOfPsalm(string $xml, string $status, string $message): void
    {
        $this->commit(['psalm.xml.dist' => $xml]);

        $this->assertSame(['psalm', $status, $message], $this->tool('psalm'));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function psalmConfigurations(): iterable
    {
        yield 'level 1 in single quotes' => ["<psalm errorLevel='1'/>", 'passed', 'psalm.xml.dist: errorLevel 1, no baseline'];
        yield 'level 2 with a baseline' => ['<psalm errorLevel="2" errorBaseline="psalm-baseline.xml">', 'failed', 'psalm.xml.dist names an error baseline, which the specification does not allow, and sets errorLevel 2 where the specification asks for 1'];
        yield 'no level' => ['<psalm resolveFromConfigFile="true">', 'failed', 'psalm.xml.dist sets errorLevel none where the specification asks for 1'];
        yield 'a level in a comment only' => ["<!-- <psalm errorLevel=\"1\"> -->\n<psalm errorLevel=\"3\">", 'failed', 'psalm.xml.dist sets errorLevel 3 where the specification asks for 1'];
        yield 'no psalm element' => ['<psalmconfig errorLevel="1"/>', 'incomplete', 'psalm.xml.dist has no psalm element'];
    }

    #[Test]
    #[DataProvider('codeStyleConfigurations')]
    public function checksTheRuleSetOfPhpCsFixer(string $php, string $status, string $message): void
    {
        $this->commit(['.php-cs-fixer.php' => $php]);

        $this->assertSame(['php-cs-fixer', $status, $message], $this->tool('php-cs-fixer'));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function codeStyleConfigurations(): iterable
    {
        yield 'the accepted alias' => ["<?php return ['@PER-CS3.0' => true, \"@PER-CS3.0:risky\" => true];", 'warning', '.php-cs-fixer.php enables @PER-CS3.0, which the specification accepts in place of @PER-CS3x0'];
        yield 'an older set' => ["<?php return ['@PER-CS2.0' => true];", 'failed', '.php-cs-fixer.php does not enable @PER-CS3x0'];
        yield 'the set in a comment only' => ["<?php\n// '@PER-CS3x0' => true,\nreturn ['@PSR12' => true];", 'failed', '.php-cs-fixer.php does not enable @PER-CS3x0'];
        yield 'invalid PHP' => ['<?php return [', 'incomplete', '.php-cs-fixer.php is not valid PHP'];
    }

    #[Test]
    #[DataProvider('phpunitConfigurations')]
    public function checksTheAttributesThatFailAPhpUnitRun(string $xml, string $status, string $message): void
    {
        $this->commit(['phpunit.xml' => $xml]);

        $this->assertSame(['phpunit', $status, $message], $this->tool('phpunit'));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function phpunitConfigurations(): iterable
    {
        yield 'true written as 1' => ['<phpunit failOnRisky="1" failOnWarning="true" failOnNotice="1" failOnDeprecation="true"/>', 'passed', 'phpunit.xml sets failOnRisky, failOnWarning, failOnNotice, failOnDeprecation to true'];
        yield 'two attributes missing' => ['<phpunit failOnRisky="true" failOnWarning="true" failOnNotice="false">', 'failed', 'phpunit.xml does not set failOnNotice, failOnDeprecation to true'];
        yield 'no phpunit element' => ['<configuration/>', 'incomplete', 'phpunit.xml has no phpunit element'];
    }

    /** @param array<string, string> $files */
    private function commit(array $files): void
    {
        foreach ($files as $name => $contents) {
            file_put_contents($this->root . '/' . $name, $contents);
        }
    }

    /** @return list<array{check: string, status: string, message: string}> */
    private function check(bool $rootConfigs = true): array
    {
        $specification = SpecificationFixture::load($this->root . '/specification');

        return new SpecificationQualityGate($specification)->check(new ProjectContext(
            projectRoot: $this->root,
            projectName: 'kariricode/demo',
            namespace: 'KaririCode\\Demo',
            phpVersion: '8.4',
            phpstanLevel: 9,
            psalmLevel: 3,
            sourceDirs: [],
            testDirs: [],
            excludeDirs: [],
            testSuites: [],
            coverageExclude: [],
            csFixerRules: [],
            rectorSets: [],
            toolVersions: [],
            rootConfigs: $rootConfigs,
        ));
    }

    /** @return array{string, string, string} */
    private function tool(string $check): array
    {
        $result = array_find($this->check(), static fn(array $result): bool => $check === $result['check']);
        $this->assertNotNull($result);

        return [$result['check'], $result['status'], $result['message']];
    }
}
