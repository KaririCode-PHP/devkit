<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Configuration;

use KaririCode\Devkit\Configuration\CognitiveExtensionFileGenerator;
use KaririCode\Devkit\Exception\QualityScriptWorkspaceException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CognitiveExtensionFileGenerator::class)]
final class CognitiveExtensionFileGeneratorTest extends TestCase
{
    #[Test]
    public function registersEveryResourceWithADistinctDestination(): void
    {
        $names = [];
        foreach (CognitiveExtensionFileGenerator::FILES as $file) {
            $generator = new CognitiveExtensionFileGenerator($file);
            self::assertSame('cognitive/' . $file, $generator->outputPath());
            $names[] = $generator->toolName();
        }

        self::assertCount(9, array_unique($names));
    }

    #[Test]
    public function refusesUnlistedResources(): void
    {
        $this->expectException(QualityScriptWorkspaceException::class);

        new CognitiveExtensionFileGenerator('../complexity.php');
    }
}
