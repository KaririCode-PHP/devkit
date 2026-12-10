<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationNamespaceResolver;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationNamespaceResolver::class)]
final class DocumentationNamespaceResolverTest extends TestCase
{
    /** @param array<string, array{namespace: string, imports: array<string, string>}> $expected */
    #[Test]
    #[DataProvider('sources')]
    public function givesEachDeclarationItsNamespaceAndClassImports(string $code, array $expected): void
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($code, TOKEN_PARSE), static fn (PhpToken $token): bool => ! $token->isIgnorable() || $token->is(T_DOC_COMMENT)));
        $contexts = [];
        foreach (new DocumentationNamespaceResolver($tokens)->contexts() as $index => $context) {
            $contexts[$tokens[$index + 1]->text] = $context;
        }

        $this->assertSame($expected, $contexts);
    }

    /** @return iterable<string, array{string, array<string, array{namespace: string, imports: array<string, string>}>}> */
    public static function sources(): iterable
    {
        yield 'no namespace' => ["<?php\nuse Root\\Thing;\nclass GlobalOne {}\n", ['GlobalOne' => ['namespace' => '', 'imports' => ['thing' => 'Root\\Thing']]]];

        $app = [
            'bar' => 'Foo\\Bar',
            'baz' => 'Foo\\Bar',
            'item' => 'Other\\Item',
            'group' => 'Foo\\Group',
            'q' => 'Foo\\Nested\\Deep',
            'real' => 'Foo\\Real',
            'documented' => 'Foo\\Documented',
        ];
        yield 'namespace statements' => [<<<'PHP'
            <?php
            namespace App;
            use Foo\Bar;
            use Foo\Bar as Baz, Other\Item;
            use Foo\{Group, Nested\Deep as Q};
            use function Foo\helper;
            use const Foo\LIMIT;
            use Foo\{function grouped, const GROUPED, Real};
            use /** Doc. */ Foo\Documented;
            $closure = function () use ($x) { return $x; };
            trait Shared {}
            class First { use Shared; }
            namespace App\Second;
            use Bar\Only;
            interface Contract {}
            enum State {}
            PHP, [
            'Shared' => ['namespace' => 'App', 'imports' => $app],
            'First' => ['namespace' => 'App', 'imports' => $app],
            'Contract' => ['namespace' => 'App\\Second', 'imports' => ['only' => 'Bar\\Only']],
            'State' => ['namespace' => 'App\\Second', 'imports' => ['only' => 'Bar\\Only']],
        ]];
        yield 'namespace blocks' => [<<<'PHP'
            <?php
            namespace Braced {
                use X\Y;
                class Inside { public function run() { $f = function () use ($y) {}; } }
            }
            namespace {
                use Z\W as Alias;
                class Outside {}
            }
            PHP, [
            'Inside' => ['namespace' => 'Braced', 'imports' => ['y' => 'X\\Y']],
            'Outside' => ['namespace' => '', 'imports' => ['alias' => 'Z\\W']],
        ]];
    }
}
