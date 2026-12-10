<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationQuality;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationQuality::class)]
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

        $this->assertSame($report, $quality->coverage($this->root));
        $this->assertSame([...$report, 'minimum' => 66], $quality->coverage($this->root, 66));
        $this->assertSame([...$report, 'minimum' => 67, 'issues' => ['PHPDoc presence is below the requested minimum.']], $quality->coverage($this->root, 67));
        $this->assertSame([...$report, 'minimum' => 0], $quality->coverage($this->root, 0));
        $this->assertSame([...$report, 'minimum' => -5], $quality->coverage($this->root, -5));
    }

    #[Test]
    public function cannotHoldAMinimumWithoutCandidates(): void
    {
        $quality = new DocumentationQuality();
        $report = ['schemaVersion' => '1.0', 'candidates' => 0, 'documented' => 0, 'undocumented' => 0, 'percentage' => null, 'minimum' => null, 'missing' => [], 'issues' => []];

        $this->assertSame($report, $quality->coverage($this->root));
        $this->assertSame([...$report, 'minimum' => 0], $quality->coverage($this->root, 0));
        $this->assertSame([...$report, 'minimum' => 1, 'issues' => ['No API candidates: coverage threshold cannot be established.']], $quality->coverage($this->root, 1));
    }
}
