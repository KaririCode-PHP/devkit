<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Quality;

use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Quality\LegacyCognitiveTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once \dirname(__DIR__, 3) . '/resources/quality/cognitive/CognitiveComplexity.php';
require_once \dirname(__DIR__, 3) . '/resources/quality/cognitive/LegacyCognitiveTransport.php';

final class LegacyCognitiveTransportTest extends TestCase
{
    private string $root;
    private const string MANIFEST = Specification::DIRECTORY . '/manifest.json';
    private const array METHODS = [
        'KaririCode\\Parser\\Core\\Lexer\\PhpLexer::scanPhp' => ['src/Core/Lexer/PhpLexer.php', 71],
        'KaririCode\\Parser\\Core\\Lexer\\NativeTokenStream::project' => ['src/Core/Lexer/NativeTokenStream.php', 62],
        'KaririCode\\Parser\\Core\\Token\\TokenCursor::join' => ['src/Core/Token/TokenCursor.php', 31],
        'KaririCode\\Parser\\Core\\Parser\\Pratt\\ExpressionParser::parse' => ['src/Core/Parser/Pratt/ExpressionParser.php', 67],
    ];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/e100-' . bin2hex(random_bytes(8));
        mkdir($this->root);
        foreach (self::METHODS as [$path]) {
            $this->fixture($path);
        }
        $this->fixture('tools/quality/devkit-instructions.json');
        $this->fixture('tools/quality/devkit-instructions.php');
        $this->write('composer.json', '{"name":"kariricode/parser"}');
        $this->write('docs/ADR/ADR-021-performance-locks.md', 'Historical performance lock.');
        $this->write('lanes.json', json_encode([
            'lanes' => ['parser-nikic/opcache'],
            'problem' => null,
            'legacy' => [
                'script' => 'tools/quality/devkit-instructions.php',
                'arguments' => [],
                'warmup' => 1,
                'reference' => null,
                'baseline' => 'tools/quality/devkit-instructions.json',
                'tolerance' => 0.01,
            ],
        ], JSON_THROW_ON_ERROR));
        $this->write(LegacyCognitiveTransport::BASELINE, $this->baseline());
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            if ($file->isDir() && ! $file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($this->root);
    }

    #[Test]
    public function transportsOnlyTheFourExactHistoricalMethods(): void
    {
        $transport = $this->load();
        self::assertSame(array_keys(self::METHODS), $transport->methods());
        foreach (self::METHODS as $method => [$path, $score]) {
            self::assertTrue($transport->accepts($this->root . '/' . $path, $method, $score));
            self::assertFalse($transport->accepts($this->root . '/' . $path, $method, $score + 1));
            self::assertFalse($transport->accepts($this->root . '/composer.json', $method, $score));
            self::assertFalse($transport->accepts($this->root . '/' . $path, $method . 'Other', $score));
        }
    }

    #[Test]
    #[DataProvider('tampering')]
    public function refusesChangesToHistoricalEvidence(string $path, string $needle, string $replacement): void
    {
        $original = file_get_contents($this->root . '/' . $path);
        self::assertIsString($original);
        $changed = str_replace($needle, $replacement, $original);
        self::assertNotSame($original, $changed);
        $this->write($path, $changed);
        $this->expectException(RuntimeException::class);
        $this->load();
    }

    /** @return iterable<string, array{string,string,string}> */
    public static function tampering(): iterable
    {
        yield 'identity' => ['composer.json', 'kariricode/parser', 'kariricode/other'];
        yield 'lane' => ['lanes.json', 'parser-nikic', 'another'];
        yield 'tolerance' => ['lanes.json', '0.01', '0.02'];
        yield 'source' => ['src/Core/Lexer/PhpLexer.php', 'function scanPhp(', 'function scanOther('];
        yield 'artifact' => ['tools/quality/devkit-instructions.php', '<?php', '<?php '];
        yield 'score-count' => [LegacyCognitiveTransport::BASELINE, '"count":1', '"count":2'];
        yield 'unknown' => [LegacyCognitiveTransport::BASELINE, 'scanPhp', 'unknownMethod'];
        yield 'duplicate-key' => [LegacyCognitiveTransport::BASELINE, '"count":1', '"count":1,"count":1'];
        yield 'wrong-adr' => [LegacyCognitiveTransport::BASELINE, 'ADR-021', 'ADR-020'];
    }

    private function load(): LegacyCognitiveTransport
    {
        return LegacyCognitiveTransport::load($this->root, self::MANIFEST, $this->root . '/lanes.json');
    }

    private function baseline(): string
    {
        $rows = [];
        foreach (array_keys(self::METHODS) as $method) {
            $rows[] = ['method' => $method, 'count' => 1, 'reason' => 'hot-path:parser-nikic/opcache', 'adr' => 'ADR-021', 'rationale' => 'Historical performance lock.'];
        }

        return json_encode(['cognitive' => $rows], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function fixture(string $path): void
    {
        $source = file_get_contents(\dirname(__DIR__, 2) . '/Fixtures/E100/' . $path . '.fixture');
        self::assertIsString($source);
        $this->write($path, $source);
    }

    private function write(string $path, string $content): void
    {
        $file = $this->root . '/' . $path;
        if (! is_dir(\dirname($file))) {
            mkdir(\dirname($file), 0o777, true);
        }
        file_put_contents($file, $content);
    }
}
