<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\Punctuation;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(Punctuation::class)]
final class PunctuationTest extends TestCase
{
    #[Test]
    public function namesTheCodeOfEachCharacter(): void
    {
        $codes = array_map(ord(...), [
            'OPENING_PARENTHESIS' => '(', 'CLOSING_PARENTHESIS' => ')', 'COMMA' => ',', 'COLON' => ':', 'SEMICOLON' => ';', 'EQUALS' => '=',
            'OPENING_BRACKET' => '[', 'CLOSING_BRACKET' => ']', 'OPENING_BRACE' => '{', 'CLOSING_BRACE' => '}',
        ]);

        $this->assertSame($codes, new ReflectionClass(Punctuation::class)->getConstants());
    }

    /**
     * @param list<int> $changes
     * @param list<int> $braceChanges
     */
    #[Test]
    #[DataProvider('sources')]
    public function followsTheDepthOfTheSource(string $source, array $changes, array $braceChanges): void
    {
        $tokens = PhpToken::tokenize('<?php ' . $source);

        $this->assertSame($changes, self::changes(Punctuation::depthChange(...), $tokens));
        $this->assertSame($braceChanges, self::changes(Punctuation::braceDepthChange(...), $tokens));
    }

    /** @return iterable<string, array{string, list<int>, list<int>}> */
    public static function sources(): iterable
    {
        yield 'a call with an array' => ['f([1]);', [1, 1, -1, -1], []];
        yield 'an attribute' => ['#[A(1)] function f() {}', [1, 1, -1, -1, 1, -1, 1, -1], [1, -1]];
        yield 'an interpolated expression' => ['"{$a[0]}";', [1, 1, -1, -1], [1, -1]];
        yield 'an interpolated name' => ['"${a}";', [1, -1], [1, -1]];
        yield 'brackets inside text' => ["'([{'; \"}\$a)\";", [], []];
    }

    /**
     * @param callable(PhpToken): int $change
     * @param list<PhpToken>          $tokens
     *
     * @return list<int> Every change of the depth, in the order of the tokens
     */
    private static function changes(callable $change, array $tokens): array
    {
        return array_values(array_filter(array_map($change, $tokens)));
    }
}
