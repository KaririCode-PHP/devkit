<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Quality;

use KaririCode\Devkit\Quality\LegacyClassComplexity;
use PhpParser\Node\Stmt\Class_;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__, 3) . '/resources/quality/cognitive/LegacyClassComplexity.php';

final class LegacyClassComplexityTest extends TestCase
{
    #[Test]
    #[DataProvider('cases')]
    public function preservesLegacyClassContribution(string $methods, int $score): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $nodes = $parser->parse('<?php class Fixture {' . $methods . '}');
        self::assertInstanceOf(Class_::class, $nodes[0] ?? null);
        $scorer = new LegacyClassComplexity();

        self::assertSame($score, $scorer->score($nodes[0]));
        self::assertSame($score, $scorer->score($nodes[0]));
    }

    /** @return iterable<string, array{string, int}> */
    public static function cases(): iterable
    {
        yield 'empty' => ['', 0];
        yield 'plain' => ['function a() { return 1; }', 0];
        yield 'boolean run' => ['function a() { return $a && $b && $c; }', 2];
        yield 'or and match are not legacy increments' => ['function a() { return match ($a || $b) { default => 1 }; }', 0];
        yield 'nested siblings' => ['function a() { if ($a) { if ($b) {} if ($c) {} } }', 4];
        yield 'explicit jumps' => ['function a() { while ($a) { break 1; continue 1; } }', 3];
        yield 'independent methods' => ['function a() { return function () { if ($a) {} }; } function b() { return function () { if ($b) {} }; }', 4];
        foreach ([999, 1000, 1001] as $boundary) {
            $methods = '';
            for ($remaining = $boundary, $index = 0; $remaining > 0; ++$index) {
                $points = min(14, $remaining);
                $methods .= 'function m' . $index . '() { return ' . implode(' && ', array_fill(0, $points + 1, '$a')) . '; }';
                $remaining -= $points;
            }
            yield 'class-boundary-' . $boundary => [$methods, $boundary];
        }
    }
}
