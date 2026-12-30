<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationRelationships;
use KaririCode\Devkit\Documentation\Relationships;
use KaririCode\Devkit\Documentation\TraitUse;
use KaririCode\Devkit\Exception\InvalidDocumentationDeclarationException;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(DocumentationRelationships::class)]
#[CoversClass(InvalidDocumentationDeclarationException::class)]
#[CoversClass(Relationships::class)]
#[CoversClass(TraitUse::class)]
final class DocumentationRelationshipsTest extends TestCase
{
    #[Test]
    public function readsTheDeclaredParentsInterfacesAndTraitUses(): void
    {
        $relationships = $this->extract(<<<'PHP'
            <?php
            namespace Demo;

            final class Child extends Base implements \Countable, Contract\Shape
            {
                use Shared;
                use First, Second {
                    First::run insteadof Second;
                    Second::run as protected runSecond;
                }

                public function run(): void
                {
                    $closure = function () use ($x) { return "{$x}"; };
                }
            }

            interface Contract extends \Stringable, namespace\Other {}

            enum Mode: string implements Contract
            {
                use Shared;
                case On = 'on';
            }
            PHP);

        $this->assertSame([
            'Child' => [
                'extends' => ['Base'],
                'implements' => ['\\Countable', 'Contract\\Shape'],
                'traitUses' => [
                    ['names' => ['Shared'], 'line' => 6, 'adaptations' => null],
                    ['names' => ['First', 'Second'], 'line' => 7, 'adaptations' => "{\n        First::run insteadof Second;\n        Second::run as protected runSecond;\n    }"],
                ],
                'backingType' => null,
            ],
            'Contract' => ['extends' => ['\\Stringable', 'namespace\\Other'], 'implements' => [], 'traitUses' => [], 'backingType' => null],
            'Mode' => ['extends' => [], 'implements' => ['Contract'], 'traitUses' => [['names' => ['Shared'], 'line' => 22, 'adaptations' => null]], 'backingType' => 'string'],
        ], $relationships);
    }

    /** Code that does not parse, read token by token: a name before any relationship keyword relates to nothing. */
    #[Test]
    public function ignoresANameThatNoRelationshipKeywordIntroduces(): void
    {
        $this->assertSame(
            ['Example' => ['extends' => ['Base'], 'implements' => [], 'traitUses' => [], 'backingType' => null]],
            $this->extract('<?php class Example Stray extends Base {}', parse: false),
        );
    }

    /** Code that does not parse, read token by token: a declaration cut short is refused, not read past its end. */
    #[Test]
    #[DataProvider('truncatedDeclarations')]
    public function refusesADeclarationCutShort(string $code, string $message): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        $this->extract($code, parse: false);
    }

    /** @return iterable<string, array{string, string}> */
    public static function truncatedDeclarations(): iterable
    {
        yield 'no body' => ['<?php class Example extends Base', 'Missing type relationship body.'];
        yield 'unclosed body' => ['<?php class Example { public function run() {}', 'Unclosed type relationship body.'];
        yield 'unclosed trait use' => ['<?php class Example { use First, Second', 'Unclosed trait use declaration.'];
        yield 'unclosed adaptation block' => ['<?php class Example { use First, Second { First::run insteadof Second;', 'Unclosed trait adaptation block.'];
    }

    /** @return array<string, array<string, mixed>> The relationships of each named declaration, by name */
    private function extract(string $code, bool $parse = true): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($code, $parse ? TOKEN_PARSE : 0),
            static fn(PhpToken $token): bool => ! $token->isIgnorable() || $token->is(T_DOC_COMMENT),
        ));
        $relationships = new DocumentationRelationships($tokens, $code);
        $declarations = [];
        foreach ($tokens as $index => $token) {
            $name = $tokens[$index + 1] ?? null;
            if ($token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM]) && null !== $name && $name->is(T_STRING)) {
                $declared = $relationships->extract($index + 1);
                $declarations[$name->text] = [...get_object_vars($declared), 'traitUses' => array_map(get_object_vars(...), $declared->traitUses)];
            }
        }

        return $declarations;
    }
}
