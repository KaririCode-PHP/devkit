<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Command;

use KaririCode\Devkit\Command\QualityScript;
use KaririCode\Devkit\Core\BundledFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(QualityScript::class)]
final class QualityScriptTest extends TestCase
{
    #[Test]
    #[DataProvider('scripts')]
    public function givesEachCommandItsBundledScriptAndWhatItReads(QualityScript $script, string $command, string $file, bool $needsToolchain, bool $reports, bool $readsRules): void
    {
        $this->assertSame(
            [$command, $file, $needsToolchain, $reports, $readsRules, $readsRules],
            [$script->command, $script->file, $script->needsToolchain, $script->reports, $script->readsSpecification, $script->readsLanes],
        );
        $this->assertSame($reports, str_contains($script->synopsis, '--json'));
        $this->assertNotSame('', $script->description);
        foreach ([$script->file, ...$script->libraries] as $bundled) {
            $this->assertStringStartsWith('<?php', BundledFiles::script($bundled));
        }
    }

    /** @return iterable<string, array{QualityScript, string, string, bool, bool, bool}> */
    public static function scripts(): iterable
    {
        yield 'complexity' => [QualityScript::complexity(), 'complexity', 'complexity.php', true, true, true];
        yield 'secret:scan' => [QualityScript::secretScan(), 'secret:scan', 'secret-scan.php', false, false, false];
        yield 'sbom' => [QualityScript::sbom(), 'sbom', 'sbom.php', false, false, false];
        yield 'config:providers' => [QualityScript::configProviders(), 'config:providers', 'config-providers.php', false, true, false];
        yield 'coverage:evidence' => [QualityScript::coverageEvidence(), 'coverage:evidence', 'coverage-evidence.php', true, false, false];
    }

    #[Test]
    public function listsEveryScriptInTheOrderOfTheHelp(): void
    {
        $this->assertSame(array_keys(iterator_to_array(self::scripts())), array_map(static fn(QualityScript $script): string => $script->command, QualityScript::all()));
    }

    #[Test]
    public function onlyTheComplexityScriptLoadsOthers(): void
    {
        $this->assertSame(['cognitive/CognitiveComplexity.php', 'cognitive/LegacyCognitiveTransport.php'], QualityScript::complexity()->libraries);
        $this->assertSame([], QualityScript::sbom()->libraries);
    }
}
