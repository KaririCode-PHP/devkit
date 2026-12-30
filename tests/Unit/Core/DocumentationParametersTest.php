<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationParameters;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Documentation\Parameter;
use KaririCode\Devkit\Exception\InvalidDocumentationLexicalStructureException;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(DocumentationParameters::class)]
#[CoversClass(InvalidDocumentationLexicalStructureException::class)]
#[CoversClass(Parameter::class)]
final class DocumentationParametersTest extends TestCase
{
    #[Test]
    public function readsEachParameterPastThePhpDocAroundItsAttributes(): void
    {
        $parameters = $this->extract(<<<'PHP'
            <?php
            function configure(
                /** The name. */ #[Sensitive] string $name,
                #[Range(min: 1, max: [9])] /** The size. */ int &$size = 1 + 2,
                ?Clock $clock /** none */ = null,
                string ...$tags,
            ) {}
            PHP);

        $this->assertSame([
            $this->parameter('name', 0, 3, 'string', attributes: ['#[Sensitive]']),
            $this->parameter('size', 1, 4, 'int', byReference: true, default: '1 + 2', attributes: ['#[Range(min: 1, max: [9])]']),
            $this->parameter('clock', 2, 5, '?Clock', default: 'null'),
            $this->parameter('tags', 3, 6, 'string', variadic: true),
        ], $parameters);
    }

    #[Test]
    public function readsThePromotedPropertiesOfAConstructor(): void
    {
        $parameters = $this->extract('<?php final class Example { public function __construct(private readonly string $name, protected(set) ?Clock $clock = null, $untyped = []) {} }');

        $this->assertSame([
            $this->parameter('name', 0, 1, 'string', modifiers: ['private', 'readonly']),
            $this->parameter('clock', 1, 1, '?Clock', default: 'null', modifiers: ['protected(set)']),
            $this->parameter('untyped', 2, 1, null, default: '[]'),
        ], $parameters);
    }

    #[Test]
    public function readsNoParameterInAnEmptyList(): void
    {
        $this->assertSame([], $this->extract('<?php function none() {}'));
    }

    /** Code that does not parse, read token by token: a parameter cut short is refused, not read past its end. */
    #[Test]
    #[DataProvider('truncatedParameters')]
    public function refusesAParameterCutShort(string $code, string $message): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        $this->extract($code, parse: false);
    }

    /** @return iterable<string, array{string, string}> */
    public static function truncatedParameters(): iterable
    {
        yield 'unclosed attribute' => ['<?php function make(#[Range(min: 1) int $size) {}', 'Unclosed parameter attribute.'];
        yield 'type without a variable' => ['<?php function make(int $size, string) {}', 'Missing declared parameter variable.'];
    }

    /** @return list<array<string, mixed>> The parameters of the first list, field by field */
    private function extract(string $code, bool $parse = true): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($code, $parse ? TOKEN_PARSE : 0),
            static fn(PhpToken $token): bool => ! $token->isIgnorable() || $token->is(T_DOC_COMMENT),
        ));
        $open = null;
        $depth = 0;
        foreach ($tokens as $index => $token) {
            if ('(' === $token->text) {
                $open ??= $index;
                ++$depth;
            }
            if (')' === $token->text && 0 === --$depth) {
                return array_map(static fn(Parameter $parameter): array => [
                    ...get_object_vars($parameter),
                    'modifiers' => array_map(static fn(Modifier $modifier): string => $modifier->value, $parameter->modifiers),
                ], new DocumentationParameters($tokens, $code)->extract((int) $open, $index));
            }
        }

        $this->fail('The source declares no parameter list.');
    }

    /**
     * @param list<string> $attributes
     * @param list<string> $modifiers
     * @return array<string, mixed>
     */
    private function parameter(string $name, int $position, int $line, ?string $type, bool $byReference = false, bool $variadic = false, ?string $default = null, array $attributes = [], array $modifiers = []): array
    {
        return [
            'name' => $name,
            'position' => $position,
            'line' => $line,
            'type' => $type,
            'byReference' => $byReference,
            'variadic' => $variadic,
            'default' => $default,
            'modifiers' => $modifiers,
            'attributes' => $attributes,
        ];
    }
}
