<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Configuration;

use DOMDocument;
use DOMXPath;
use KaririCode\Devkit\Configuration\CsFixerConfigGenerator;
use KaririCode\Devkit\Configuration\PhpStanConfigGenerator;
use KaririCode\Devkit\Configuration\PhpUnitConfigGenerator;
use KaririCode\Devkit\Configuration\PsalmConfigGenerator;
use KaririCode\Devkit\Configuration\RectorConfigGenerator;
use KaririCode\Devkit\Core\ProjectContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PhpToken;

/**
 * A directory or a suite name comes from composer.json or from the file system and may hold any character:
 * each generator encodes it for the format it writes, so no name can end a string or open an element.
 */
#[CoversClass(PsalmConfigGenerator::class)]
#[CoversClass(PhpUnitConfigGenerator::class)]
#[CoversClass(CsFixerConfigGenerator::class)]
#[CoversClass(RectorConfigGenerator::class)]
#[CoversClass(PhpStanConfigGenerator::class)]
#[UsesClass(ProjectContext::class)]
final class GeneratedConfigEncodingTest extends TestCase
{
    private const string HOSTILE = "src'\"<&>";

    #[Test]
    public function psalmNamesTheDirectoryInAWellFormedAttribute(): void
    {
        $xpath = $this->xml(new PsalmConfigGenerator()->generate($this->context()));
        $xpath->registerNamespace('p', 'https://getpsalm.org/schema/config');

        $this->assertSame('../' . self::HOSTILE, $xpath->evaluate('string(//p:projectFiles/p:directory[1]/@name)'));
    }

    #[Test]
    public function phpUnitNamesTheSuiteAndItsDirectoryInWellFormedXml(): void
    {
        $xpath = $this->xml(new PhpUnitConfigGenerator()->generate($this->context()));

        $this->assertSame('Unit<&"', $xpath->evaluate('string(//testsuite[1]/@name)'));
        $this->assertSame('../tests/' . self::HOSTILE, $xpath->evaluate('string(//testsuite[1]/directory)'));
        $this->assertSame('../' . self::HOSTILE, $xpath->evaluate('string(//source/include/directory[1])'));
    }

    #[Test]
    public function csFixerWritesTheDirectoryAsOnePhpString(): void
    {
        $this->assertContains("'/../" . self::HOSTILE . "'", $this->strings(new CsFixerConfigGenerator()->generate($this->context())));
    }

    #[Test]
    public function rectorWritesTheDirectoryAsOnePhpString(): void
    {
        $this->assertContains("'/../" . self::HOSTILE . "'", $this->strings(new RectorConfigGenerator()->generate($this->context())));
    }

    #[Test]
    public function phpStanQuotesAPathThatIsNotPlainPathCharacters(): void
    {
        $neon = new PhpStanConfigGenerator()->generate($this->context());

        $this->assertStringContainsString("        - \"../src'\\\"<&>\"\n", $neon);
        $this->assertStringContainsString("        - \"../src/x'\\\"<&> (?)\"", $neon);
    }

    #[Test]
    public function phpStanWritesAPlainPathAsItIs(): void
    {
        $neon = new PhpStanConfigGenerator()->generate($this->context('/project/src', 'src/Contract'));

        $this->assertStringContainsString("        - ../src\n", $neon);
        $this->assertStringContainsString('        - ../src/Contract (?)', $neon);
    }

    private function context(string $source = '/project/' . self::HOSTILE, string $excluded = 'src/x' . "'\"<&>"): ProjectContext
    {
        return new ProjectContext(
            projectRoot: '/project',
            projectName: 'test/project',
            namespace: 'Test\\Project',
            phpVersion: '8.4',
            phpstanLevel: 9,
            psalmLevel: 3,
            sourceDirs: [$source],
            testDirs: ['/project/tests/' . self::HOSTILE],
            excludeDirs: [$excluded],
            testSuites: ['Unit<&"' => 'tests/' . self::HOSTILE],
            coverageExclude: [],
            csFixerRules: [],
            rectorSets: [],
            toolVersions: [],
        );
    }

    private function xml(string $xml): DOMXPath
    {
        $document = new DOMDocument();
        $this->assertTrue($document->loadXML($xml, LIBXML_NONET), 'The generated XML is not well formed.');

        return new DOMXPath($document);
    }

    /**
     * The string literals of generated PHP, as written; tokenizing with TOKEN_PARSE fails on a syntax error.
     *
     * @return list<string>
     */
    private function strings(string $php): array
    {
        $literals = array_filter(PhpToken::tokenize($php, TOKEN_PARSE), static fn(PhpToken $token): bool => $token->is(T_CONSTANT_ENCAPSED_STRING));

        return array_values(array_map(static fn(PhpToken $token): string => str_replace("\\'", "'", $token->text), $literals));
    }
}
