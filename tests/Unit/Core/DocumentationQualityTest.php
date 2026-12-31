<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationQuality;
use KaririCode\Devkit\Documentation\ApiCoverage;
use KaririCode\Devkit\Documentation\ApiCoverageRecord;
use KaririCode\Devkit\Documentation\CoverageMinimum;
use KaririCode\Devkit\Documentation\ExampleVerification;
use KaririCode\Devkit\Documentation\ExampleVerificationRecord;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\MissingPhpDoc;
use KaririCode\Devkit\Documentation\Percentage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationQuality::class)]
#[CoversClass(ExampleVerification::class)]
#[CoversClass(ExampleVerificationRecord::class)]
#[CoversClass(ApiCoverage::class)]
#[CoversClass(ApiCoverageRecord::class)]
#[CoversClass(MissingPhpDoc::class)]
#[CoversClass(CoverageMinimum::class)]
#[CoversClass(Percentage::class)]
#[CoversClass(KnowledgeSection::class)]
final class DocumentationQualityTest extends DocumentationProjectTestCase
{
    #[Test]
    public function measuresThePhpDocOfTheApiCandidatesAgainstAMinimum(): void
    {
        $this->write('src/Service.php', "<?php\n\n/** @api */\nclass Service\n{\n    /** Run it. */\n    public function run(): void {}\n\n    public function stop(): void {}\n}\n");
        $quality = new DocumentationQuality();
        $report = [
            'schemaVersion' => '1.0',
            'candidates' => 3,
            'documented' => 2,
            'undocumented' => 1,
            'percentage' => 66.67,
            'minimum' => null,
            'missing' => [['owner' => 'Service', 'kind' => 'method', 'name' => 'stop', 'line' => 9]],
            'issues' => [],
        ];

        $this->assertSame($report, ApiCoverageRecord::fields($quality->coverage($this->root)));
        $this->assertSame([...$report, 'minimum' => 66], ApiCoverageRecord::fields($quality->coverage($this->root, CoverageMinimum::ofOption('--min=66'))));
        $this->assertSame([...$report, 'minimum' => 67, 'issues' => ['PHPDoc presence is below the requested minimum.']], ApiCoverageRecord::fields($quality->coverage($this->root, CoverageMinimum::ofOption('--min=67'))));
        $this->assertSame([...$report, 'minimum' => 0], ApiCoverageRecord::fields($quality->coverage($this->root, CoverageMinimum::ofOption('--min=0'))));
    }

    #[Test]
    public function cannotHoldAMinimumWithoutCandidates(): void
    {
        $quality = new DocumentationQuality();
        $report = ['schemaVersion' => '1.0', 'candidates' => 0, 'documented' => 0, 'undocumented' => 0, 'percentage' => null, 'minimum' => null, 'missing' => [], 'issues' => []];

        $this->assertSame($report, ApiCoverageRecord::fields($quality->coverage($this->root)));
        $this->assertSame([...$report, 'minimum' => 0], ApiCoverageRecord::fields($quality->coverage($this->root, CoverageMinimum::ofOption('--min=0'))));
        $this->assertSame([...$report, 'minimum' => 1, 'issues' => ['No API candidates: coverage threshold cannot be established.']], ApiCoverageRecord::fields($quality->coverage($this->root, CoverageMinimum::ofOption('--min=1'))));
    }

    #[Test]
    public function holdsEveryExampleToPhpSyntaxAndToAnOpeningTagOnRequest(): void
    {
        $this->write('README.md', "# Example\n~~~php\n<?php echo 1;\n~~~\n~~~php\necho 2;\n~~~\n~~~php\n<?php echo ;\n~~~\n~~~php\n<?php echo 4;\n~~~\n");
        $quality = new DocumentationQuality();
        $example = static fn(string $code, int $line, string $syntax): array => ['path' => 'README.md', 'startLine' => $line, 'endLine' => $line, 'sha256' => hash('sha256', $code), 'syntax' => $syntax];
        $document = [
            'schemaVersion' => '1.0',
            'parsed' => 2,
            'invalid' => 1,
            'fragments' => 1,
            'requireComplete' => false,
            'examples' => [$example('<?php echo 1;', 3, 'parsed'), $example('echo 2;', 6, 'fragment'), $example('<?php echo ;', 9, 'invalid'), $example('<?php echo 4;', 12, 'parsed')],
            'issues' => ['README.md:9: invalid PHP syntax'],
        ];

        $this->assertSame($document, ExampleVerificationRecord::fields($quality->verifyExamples($this->root)));
        $this->assertSame(
            [...$document, 'requireComplete' => true, 'issues' => ['README.md:6: PHP fragment requires a complete opening tag', 'README.md:9: invalid PHP syntax']],
            ExampleVerificationRecord::fields($quality->verifyExamples($this->root, true)),
        );
    }
}
