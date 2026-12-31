<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Core\DocumentationPhpDoc;
use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Documentation\ApiSurfaceRecord;
use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\DeclarationPrefixRecord;
use KaririCode\Devkit\Documentation\Declarations;
use KaririCode\Devkit\Documentation\DeclarationsRecord;
use KaririCode\Devkit\Documentation\HierarchyRecord;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\Member;
use KaririCode\Devkit\Documentation\MemberCompositionRecord;
use KaririCode\Devkit\Documentation\MemberRecord;
use KaririCode\Devkit\Documentation\Method;
use KaririCode\Devkit\Documentation\MethodCompositionRecord;
use KaririCode\Devkit\Documentation\MethodRecord;
use KaririCode\Devkit\Documentation\PhpDoc;
use KaririCode\Devkit\Documentation\PhpDocTag;
use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\SymbolRecord;
use KaririCode\Devkit\Documentation\TypeResolutionsRecord;
use KaririCode\Devkit\Tests\Unit\Core\DocumentationProjectTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(SymbolRecord::class)]
#[CoversClass(DeclarationPrefix::class)]
#[CoversClass(DeclarationPrefixRecord::class)]
#[CoversClass(Declarations::class)]
#[CoversClass(DeclarationsRecord::class)]
#[CoversClass(DocumentationPhpDoc::class)]
#[CoversClass(Member::class)]
#[CoversClass(MemberRecord::class)]
#[CoversClass(Method::class)]
#[CoversClass(MethodRecord::class)]
#[CoversClass(PhpDoc::class)]
#[CoversClass(PhpDocTag::class)]
#[CoversClass(Symbol::class)]
#[CoversClass(TypeResolutionsRecord::class)]
#[CoversClass(ApiSurfaceRecord::class)]
#[CoversClass(HierarchyRecord::class)]
#[CoversClass(MemberCompositionRecord::class)]
#[CoversClass(MethodCompositionRecord::class)]
#[CoversClass(KnowledgeSection::class)]
final class SymbolRecordTest extends DocumentationProjectTestCase
{
    private const string PERSON = <<<'PHP'
        <?php
        namespace Demo;

        use Vendor\Clock as Time;

        /**
         * A person.
         *
         * @api
         * @See Mode For the mode
         */
        #[Entity]
        final class Person extends Animal implements \Countable
        {
            use Greets { greet as public; }

            /** @var int */
            public const int LIMIT = 3;

            public ?Time $since = null { get => $this->since; }

            /** @internal */
            public static function &make(#[Sensitive] private readonly string $name = 'x', self|int &...$others): static {}
        }

        PHP;

    #[Test]
    public function encodesEverythingTheSourceSaysOfADeclaration(): void
    {
        $this->write('src/Person.php', self::PERSON);
        [$person] = new DocumentationSymbols()->extract($this->root)->symbols;
        $builtin = static fn(string $name): array => ['expression' => $name, 'atoms' => [['raw' => $name, 'kind' => 'builtin', 'target' => $name]], 'complete' => true];

        $this->assertSame([
            'name' => 'Demo\\Person',
            'kind' => 'class',
            'path' => 'src/Person.php',
            'line' => 13,
            'sha256' => hash('sha256', self::PERSON),
            'modifiers' => ['final'],
            'attributes' => ['#[Entity]'],
            'phpDoc' => "/**\n * A person.\n *\n * @api\n * @See Mode For the mode\n */",
            'internal' => false,
            'methods' => [[
                'name' => 'make',
                'line' => 23,
                'visibility' => 'public',
                'signature' => "function &make(#[Sensitive] private readonly string \$name = 'x', self|int &...\$others): static",
                'parameters' => "#[Sensitive] private readonly string \$name = 'x', self|int &...\$others",
                'parameterDetails' => [
                    [
                        'name' => 'name',
                        'position' => 0,
                        'line' => 23,
                        'type' => 'string',
                        'byReference' => false,
                        'variadic' => false,
                        'hasDefault' => true,
                        'defaultExpression' => "'x'",
                        'modifiers' => ['private', 'readonly'],
                        'attributes' => ['#[Sensitive]'],
                        'promoted' => true,
                    ],
                    [
                        'name' => 'others',
                        'position' => 1,
                        'line' => 23,
                        'type' => 'self|int',
                        'byReference' => true,
                        'variadic' => true,
                        'hasDefault' => false,
                        'defaultExpression' => null,
                        'modifiers' => [],
                        'attributes' => [],
                        'promoted' => false,
                    ],
                ],
                'returnType' => 'static',
                'returnsByReference' => true,
                'modifiers' => ['public', 'static'],
                'attributes' => [],
                'phpDoc' => '/** @internal */',
                'internal' => true,
            ]],
            'members' => [
                [
                    'kind' => 'constant',
                    'name' => 'LIMIT',
                    'line' => 18,
                    'type' => 'int',
                    'modifiers' => ['public'],
                    'attributes' => [],
                    'phpDoc' => '/** @var int */',
                    'internal' => false,
                    'hasValue' => true,
                    'valueExpression' => '3',
                    'declaration' => "/** @var int */\n    public const int LIMIT = 3;",
                    'hooks' => null,
                    'hookDetails' => [],
                ],
                [
                    'kind' => 'property',
                    'name' => 'since',
                    'line' => 20,
                    'type' => '?Time',
                    'modifiers' => ['public'],
                    'attributes' => [],
                    'phpDoc' => null,
                    'internal' => false,
                    'hasValue' => true,
                    'valueExpression' => 'null',
                    'declaration' => 'public ?Time $since = null { get => $this->since; }',
                    'hooks' => '{ get => $this->since; }',
                    'hookDetails' => [['kind' => 'get', 'signature' => 'get', 'bodyKind' => 'expression', 'final' => false, 'returnsByReference' => false]],
                ],
            ],
            'relationships' => [
                'extends' => ['Animal'],
                'implements' => ['\\Countable'],
                'traitUses' => [['names' => ['Greets'], 'line' => 15, 'adaptations' => '{ greet as public; }']],
                'backingType' => null,
            ],
            'resolvedRelationships' => ['extends' => ['Demo\\Animal'], 'implements' => ['Countable'], 'traitUses' => [['Demo\\Greets']]],
            'namespaceContext' => ['namespace' => 'Demo', 'imports' => ['time' => 'Vendor\\Clock']],
            'typeResolutions' => [
                'methods' => [[
                    'returnType' => ['expression' => 'static', 'atoms' => [['raw' => 'static', 'kind' => 'contextual', 'target' => null]], 'complete' => false],
                    'parameters' => [
                        $builtin('string'),
                        [
                            'expression' => '\\Demo\\Person|int',
                            'atoms' => [['raw' => 'self', 'kind' => 'contextual', 'target' => 'Demo\\Person'], ['raw' => 'int', 'kind' => 'builtin', 'target' => 'int']],
                            'complete' => true,
                        ],
                    ],
                ]],
                'members' => [
                    $builtin('int'),
                    ['expression' => '?\\Vendor\\Clock', 'atoms' => [['raw' => 'Time', 'kind' => 'class-like', 'target' => 'Vendor\\Clock']], 'complete' => true],
                ],
            ],
            'phpDocTags' => [
                'type' => [['name' => 'api', 'value' => ''], ['name' => 'see', 'value' => 'Mode For the mode']],
                'methods' => [[['name' => 'internal', 'value' => '']]],
                'members' => [[['name' => 'var', 'value' => 'int']], []],
            ],
        ], SymbolRecord::fields($person));
    }

    #[Test]
    public function encodesTheScalarTypeOfAnEnumAndItsUntypedCases(): void
    {
        $this->write('src/Mode.php', "<?php\nnamespace Demo;\n\nenum Mode: string { case On = 'on'; case Off = 'off'; }\n");
        [$mode] = new DocumentationSymbols()->extract($this->root)->symbols;

        $fields = SymbolRecord::fields($mode);

        $this->assertSame('enum', $fields['kind']);
        $this->assertSame(['extends' => [], 'implements' => [], 'traitUses' => [], 'backingType' => 'string'], $fields['relationships']);
        $this->assertSame(['methods' => [], 'members' => [null, null]], $fields['typeResolutions']);
        $this->assertSame(['type' => [], 'methods' => [], 'members' => [[], []]], $fields['phpDocTags']);
    }

    /** Every part of the document has its own encoder, which another test asserts field by field. */
    #[Test]
    public function encodesTheDeclarationsOfAProjectPartByPart(): void
    {
        $this->write('src/Person.php', self::PERSON);
        $declarations = new DocumentationSymbols()->extract($this->root);

        $this->assertCount(1, $declarations->symbols);
        $this->assertSame([
            'schemaVersion' => '1.11',
            'symbols' => [SymbolRecord::fields($declarations->symbols[0])],
            'hierarchies' => [HierarchyRecord::fields($declarations->hierarchies[0])],
            'methodCompositions' => [MethodCompositionRecord::fields($declarations->methodCompositions[0])],
            'memberCompositions' => [MemberCompositionRecord::fields($declarations->memberCompositions[0])],
            'apiSurfaces' => [ApiSurfaceRecord::fields($declarations->apiSurfaces[0])],
        ], DeclarationsRecord::fields($declarations));
    }
}
