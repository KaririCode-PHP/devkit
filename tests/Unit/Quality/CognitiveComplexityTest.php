<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Quality;

use KaririCode\Devkit\Quality\CognitiveComplexity;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__, 3) . '/resources/quality/cognitive/CognitiveComplexity.php';

final class CognitiveComplexityTest extends TestCase
{
    #[Test]
    #[DataProvider('cases')]
    public function measuresTheExpectedScore(string $body, int $expected): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $nodes = $parser->parse('<?php function fixture() {' . $body . '}');
        self::assertInstanceOf(Function_::class, $nodes[0] ?? null);
        $scorer = new CognitiveComplexity();

        self::assertSame($expected, $scorer->score($nodes[0]));
        self::assertSame($expected, $scorer->score($nodes[0]));
    }

    #[Test]
    public function directMethodRecursionHasNoReferenceIncrement(): void
    {
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $nodes = $parser->parse('<?php class Fixture { public function visit() { return $this->visit(); } }');
        self::assertInstanceOf(Class_::class, $nodes[0] ?? null);

        $method = $nodes[0]->getMethods()[0];
        self::assertSame(0, new CognitiveComplexity()->score($method));
    }

    /** @return iterable<string, array{string, int}> */
    public static function cases(): iterable
    {
        foreach ([14, 15, 16] as $score) {
            yield 'boundary-' . $score => [str_repeat('if ($a) { ++$x; }', $score), $score];
        }

        yield 'no-flow-break' => ['return 0;', 0];
        yield 'and-run' => ['return $a && $b && $c;', 1];
        yield 'or-run' => ['return $a || $b || $c;', 1];
        yield 'mixed-runs' => ['return $a && $b || $c && $d;', 3];
        yield 'logical-and-run' => ['$a and $b and $c;', 1];
        yield 'logical-or-run' => ['$a or $b or $c;', 1];
        yield 'match' => ['return match ($a) { 1 => 2, default => 3 };', 1];
        yield 'catch' => ['try { throw new \RuntimeException(); } catch (\RuntimeException) { return 1; }', 1];
        yield 'nested-ternary' => ['return $a ? ($b ? 1 : 2) : 3;', 3];
        yield 'nested-closure' => ['return static fn() => static function () { if ($a) { return 1; } };', 3];
        yield 'sibling-nested-decisions' => ['if ($a) { if ($b) { ++$x; } if ($c) { ++$x; } }', 5];
        yield 'else-if-else' => ['if ($a) { ++$x; } elseif ($b) { --$x; } else { $x = 0; }', 3];
        yield 'break-and-continue' => ['while ($a) { break; continue; }', 1];
        yield 'labeled-jumps' => ['while ($a) { while ($b) { break 2; continue 2; } }', 5];
        // These scores were verified against the actual 1.3.0 reference scorer.
        yield 'nested-elseif' => ['if ($a) {} elseif ($b) { if ($c) {} }', 4];
        yield 'nested-else' => ['if ($a) {} elseif ($b) {} else { if ($c) {} }', 5];
        yield 'elseif-condition' => ['if ($a) {} elseif ($b ? $c : $d) {}', 4];
        yield 'explicit-one-jumps' => ['while ($a) { break 1; continue 1; }', 3];
        yield 'boolean-condition' => ['if ($a && $b && $c) {}', 2];
        yield 'grouped-boolean' => ['return ($a && $b) || ($c && $d);', 3];
        yield 'negated-group' => ['return $a && !($b && $c);', 2];
        yield 'parentheses-only' => ['return ($a && $b) && ($c && $d);', 1];
        yield 'anonymous-class' => ['return new class { public function m() { if ($a) {} } };', 1];
        yield 'anonymous-class-nested' => ['if ($a) { return new class { public function m() { if ($b) {} } }; }', 3];
        yield 'direct-function-recursion' => ['return fixture();', 0];
        yield 'goto' => ['goto done; done: return 0;', 1];
    }
}
