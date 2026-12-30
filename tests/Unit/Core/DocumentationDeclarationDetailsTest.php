<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationDeclarationDetails;
use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\DeclarationPrefixRecord;
use KaririCode\Devkit\Documentation\Method;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Exception\InvalidDocumentationDeclarationException;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(DocumentationDeclarationDetails::class)]
#[CoversClass(DeclarationPrefix::class)]
#[CoversClass(DeclarationPrefixRecord::class)]
#[CoversClass(Method::class)]
#[CoversClass(InvalidDocumentationDeclarationException::class)]
final class DocumentationDeclarationDetailsTest extends TestCase
{
    private const string EXAMPLE = <<<'PHP'
        <?php
        /** Example. @internal */
        #[Entity, Table('example')]
        #[Immutable([1, 2])]
        abstract readonly class Example
        {
            /** Makes one. */
            #[Pure]
            final public static function make(int $size = max(1, 2), string ...$names): static { return new static(); }

            protected function &cache(): array { static $cache = []; $f = function () { return "{$this->x}"; }; return $cache; }

            private function /** Named after a comment. */ named() {}

            abstract public function shape(): void;

            function legacy(): ?string {}
        }
        PHP;

    #[Test]
    public function readsTheModifiersAttributesAndPhpDocBeforeADeclaration(): void
    {
        [$details, $class] = $this->parse(self::EXAMPLE);

        $this->assertSame([
            'modifiers' => ['abstract', 'readonly'],
            'attributes' => ["#[Entity, Table('example')]", '#[Immutable([1, 2])]'],
            'phpDoc' => '/** Example. @internal */',
            'internal' => true,
        ], DeclarationPrefixRecord::fields($details->prefix($class)));
    }

    #[Test]
    public function readsADeclarationWithoutPhpDocAsPublicApi(): void
    {
        [$details, $class] = $this->parse("<?php\nfinal class Example {}\n");

        $this->assertSame(['modifiers' => ['final'], 'attributes' => [], 'phpDoc' => null, 'internal' => false], DeclarationPrefixRecord::fields($details->prefix($class)));
    }

    #[Test]
    public function readsTheMethodsDeclaredDirectlyInTheBody(): void
    {
        [$details, $class] = $this->parse(self::EXAMPLE);

        $methods = array_map(static fn(Method $method): array => [
            $method->name,
            $method->line,
            $method->prefix->visibility()->value,
            $method->signature,
            $method->parameterList,
            \count($method->parameters),
            $method->returnType,
            $method->returnsByReference,
            array_map(static fn(Modifier $modifier): string => $modifier->value, $method->prefix->modifiers),
            $method->prefix->attributes,
            $method->prefix->phpDoc?->text,
        ], $details->methods($class + 1));

        $this->assertSame([
            ['make', 9, 'public', 'function make(int $size = max(1, 2), string ...$names): static', 'int $size = max(1, 2), string ...$names', 2, 'static', false, ['final', 'public', 'static'], ['#[Pure]'], '/** Makes one. */'],
            ['cache', 11, 'protected', 'function &cache(): array', '', 0, 'array', true, ['protected'], [], null],
            // PHPDoc precedes the element it describes, so a comment after `function` is part of the signature and
            // describes nothing, although the reflection of PHP gives it as the doc comment of the method.
            ['named', 13, 'private', 'function /** Named after a comment. */ named()', '', 0, null, false, ['private'], [], null],
            ['shape', 15, 'public', 'function shape(): void', '', 0, 'void', false, ['abstract', 'public'], [], null],
            ['legacy', 17, 'public', 'function legacy(): ?string', '', 0, '?string', false, [], [], null],
        ], $methods);
    }

    /** Code that does not parse, read token by token: a keyword without a name or a parameter list declares nothing. */
    #[Test]
    public function skipsAFunctionKeywordThatDeclaresNoMethod(): void
    {
        [$details, $class] = $this->parse('<?php class Example { function () {} function broken; function kept() {} }', parse: false);

        $this->assertSame(['kept'], array_column($details->methods($class + 1), 'name'));
    }

    /** Code that does not parse, read token by token: an array before a declaration is no attribute of it. */
    #[Test]
    #[DataProvider('bracketsThatOpenNoAttribute')]
    public function stopsAtABracketThatClosesNoAttribute(string $code): void
    {
        [$details, $class] = $this->parse($code, parse: false);

        $this->assertSame(['modifiers' => ['final'], 'attributes' => [], 'phpDoc' => null, 'internal' => false], DeclarationPrefixRecord::fields($details->prefix($class)));
    }

    /** @return iterable<string, array{string}> */
    public static function bracketsThatOpenNoAttribute(): iterable
    {
        yield 'an array' => ["<?php /** Not the class's. */ \$list = [1]\nfinal class Example {}"];
        yield 'a bracket that nothing opens' => ['<?php ] final class Example {}'];
    }

    /** Code that does not parse, read token by token: a declaration cut short is refused, not read past its end. */
    #[Test]
    #[DataProvider('truncatedDeclarations')]
    public function refusesADeclarationCutShort(string $code, string $message): void
    {
        [$details, $class] = $this->parse($code, parse: false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        $details->methods($class + 1);
    }

    /** @return iterable<string, array{string, string}> */
    public static function truncatedDeclarations(): iterable
    {
        yield 'no body' => ['<?php class Example', 'Missing declaration body.'];
        yield 'unclosed parameter list' => ['<?php class Example { function make(int $size', 'Unclosed method parameter list.'];
        yield 'unclosed signature' => ['<?php class Example { function make(): int', 'Unclosed method signature.'];
    }

    /**
     * The details of a source, as DocumentationSymbols reads it, and the index of its class keyword.
     *
     * @return array{DocumentationDeclarationDetails, int}
     */
    private function parse(string $code, bool $parse = true): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($code, $parse ? TOKEN_PARSE : 0),
            static fn(PhpToken $token): bool => ! $token->isIgnorable() || $token->is(T_DOC_COMMENT),
        ));
        foreach ($tokens as $index => $token) {
            if ($token->is(T_CLASS)) {
                return [new DocumentationDeclarationDetails($tokens, $code), $index];
            }
        }

        $this->fail('The source declares no class.');
    }
}
