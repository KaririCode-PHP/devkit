<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Configuration;

use KaririCode\Devkit\Configuration\CognitiveExtensionFile;
use KaririCode\Devkit\Configuration\CognitiveExtensionFileGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CognitiveExtensionFileGenerator::class)]
#[CoversClass(CognitiveExtensionFile::class)]
final class CognitiveExtensionFileGeneratorTest extends TestCase
{
    #[Test]
    public function registersEveryResourceWithADistinctDestination(): void
    {
        $names = [];
        foreach (CognitiveExtensionFile::cases() as $file) {
            $generator = new CognitiveExtensionFileGenerator($file);
            self::assertSame('cognitive/' . $file->value, $generator->outputPath());
            $names[] = $generator->toolName();
        }

        self::assertCount(9, array_unique($names));
    }
}
