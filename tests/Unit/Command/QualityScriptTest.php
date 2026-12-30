<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Command;

use KaririCode\Devkit\Command\QualityScript;
use KaririCode\Devkit\Core\BundledFiles;
use KaririCode\Devkit\Exception\UnknownQualityScriptException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(QualityScript::class)]
final class QualityScriptTest extends TestCase
{
    #[Test]
    #[DataProvider('commands')]
    public function givesEachCommandItsBundledScriptAndWhatItReads(string $command, string $file, bool $needsToolchain, bool $reports, bool $readsRules): void
    {
        $script = QualityScript::of($command);

        $this->assertSame([$file, $needsToolchain, $reports, $readsRules, $readsRules], [$script->file, $script->needsToolchain, $script->reports, $script->readsSpecification, $script->readsLanes]);
        $this->assertSame($reports, str_contains($script->synopsis, '--json'));
        $this->assertNotSame('', $script->description);
        foreach ([$script->file, ...$script->libraries] as $bundled) {
            $this->assertStringStartsWith('<?php', BundledFiles::script($bundled));
        }
    }

    /** @return iterable<string, array{string, string, bool, bool, bool}> */
    public static function commands(): iterable
    {
        yield 'complexity' => ['complexity', 'complexity.php', true, true, true];
        yield 'secret:scan' => ['secret:scan', 'secret-scan.php', false, false, false];
        yield 'sbom' => ['sbom', 'sbom.php', false, false, false];
        yield 'config:providers' => ['config:providers', 'config-providers.php', false, true, false];
        yield 'coverage:evidence' => ['coverage:evidence', 'coverage-evidence.php', true, false, false];
    }

    #[Test]
    public function onlyTheComplexityScriptLoadsOthers(): void
    {
        $this->assertSame(['cognitive/CognitiveComplexity.php', 'cognitive/LegacyCognitiveTransport.php'], QualityScript::of('complexity')->libraries);
        $this->assertSame([], QualityScript::of('sbom')->libraries);
    }

    #[Test]
    public function refusesACommandWithoutABundledScript(): void
    {
        $this->expectExceptionObject(UnknownQualityScriptException::commandNotBundled());

        QualityScript::of('../secret-scan');
    }
}
