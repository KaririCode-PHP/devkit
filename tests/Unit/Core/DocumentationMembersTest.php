<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationMembers;
use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\Member;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Exception\InvalidDocumentationLexicalStructureException;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

#[CoversClass(DocumentationMembers::class)]
#[CoversClass(Member::class)]
#[CoversClass(DeclarationPrefix::class)]
#[CoversClass(InvalidDocumentationLexicalStructureException::class)]
final class DocumentationMembersTest extends DocumentationProjectTestCase
{
    #[Test]
    public function readsTheTypeModifiersAttributesAndPhpDocBeforeEachMember(): void
    {
        $this->write('src/Members.php', <<<'PHP'
            <?php
            namespace Demo;

            class Members
            {
                /** First. */
                /** @internal Second. */
                #[Example([1, 2])] #[Other]
                public private(set) string $label = 'a';
                var $legacy;
                final public const int|string ONE = 1;
                public readonly \Demo\Type&\Countable $both;
                static protected ?array $first = [1, 2], $second = null;
                /** @INTERNAL */
                private const RAW = [1, 2];
                public string $display {
                    get => $this->label;
                }
            }
            enum State: string
            {
                /** Ready. @internal */
                #[Example]
                case Ready = 'ready';
                const DEFAULT = self::Ready;
            }

            PHP);
        $prefixes = [];
        foreach (new DocumentationSymbols()->extract($this->root)->symbols as $symbol) {
            foreach ($symbol->members as $member) {
                $modifiers = array_map(static fn(Modifier $modifier): string => $modifier->value, $member->prefix->modifiers);
                $prefixes[] = [$member->kind->value, $member->name, $member->type, $modifiers, $member->prefix->attributes, $member->prefix->phpDoc?->text, $member->prefix->isInternal()];
            }
        }

        $this->assertSame([
            ['property', 'label', 'string', ['public', 'private(set)'], ['#[Example([1, 2])]', '#[Other]'], '/** @internal Second. */', true],
            ['property', 'legacy', null, ['var'], [], null, false],
            ['constant', 'ONE', 'int|string', ['final', 'public'], [], null, false],
            ['property', 'both', '\\Demo\\Type&\\Countable', ['public', 'readonly'], [], null, false],
            ['property', 'first', '?array', ['static', 'protected'], [], null, false],
            ['property', 'second', '?array', ['static', 'protected'], [], null, false],
            ['constant', 'RAW', null, ['private'], [], '/** @INTERNAL */', true],
            ['property', 'display', 'string', ['public'], [], null, false],
            ['enum-case', 'Ready', null, [], ['#[Example]'], '/** Ready. @internal */', true],
            ['constant', 'DEFAULT', null, [], [], null, false],
        ], $prefixes);
    }

    /** Code that does not parse, read token by token: a statement without a member declares none. */
    #[Test]
    public function skipsAStatementThatDeclaresNoMember(): void
    {
        $members = $this->members('<?php class Example { use Shared; ; public; public function run() {}; public const LIMIT = 3; }');

        $this->assertSame([['constant', 'LIMIT', '3']], array_map(static fn(Member $member): array => [$member->kind->value, $member->name, $member->value], $members));
    }

    /** Code that does not parse, read token by token: a declaration cut short is refused, not read past its end. */
    #[Test]
    #[DataProvider('truncatedDeclarations')]
    public function refusesADeclarationCutShort(string $code, string $message): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        $this->members($code);
    }

    /** @return iterable<string, array{string, string}> */
    public static function truncatedDeclarations(): iterable
    {
        yield 'no body' => ['<?php class Example', 'Missing type declaration body.'];
        yield 'unclosed member body' => ['<?php class Example { public string $name { get => $this->name;', 'Unclosed member body.'];
        yield 'property without a name after a comma' => ['<?php class Example { public $first = 1, 2; }', 'Missing member name.'];
    }

    /**
     * The members of the class a source declares, read from its tokens as they are, without parsing them.
     *
     * @return list<Member>
     */
    private function members(string $code): array
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($code), static fn(PhpToken $token): bool => ! $token->isIgnorable() || $token->is(T_DOC_COMMENT)));

        return new DocumentationMembers($tokens, $code)->extract(1);
    }
}
