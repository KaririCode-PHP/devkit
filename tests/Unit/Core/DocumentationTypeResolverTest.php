<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationNamespaceResolver;
use KaririCode\Devkit\Core\DocumentationTypeResolver;
use KaririCode\Devkit\Documentation\ContextualName;
use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\Member;
use KaririCode\Devkit\Documentation\MemberKind;
use KaririCode\Devkit\Documentation\Method;
use KaririCode\Devkit\Documentation\MethodTypes;
use KaririCode\Devkit\Documentation\NamespaceContext;
use KaririCode\Devkit\Documentation\Parameter;
use KaririCode\Devkit\Documentation\SymbolKind;
use KaririCode\Devkit\Documentation\TypeAtom;
use KaririCode\Devkit\Documentation\TypeAtomKind;
use KaririCode\Devkit\Documentation\TypeResolution;
use KaririCode\Devkit\Documentation\TypeResolutions;
use KaririCode\Devkit\Documentation\TypeResolutionsRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationTypeResolver::class)]
#[CoversClass(TypeAtom::class)]
#[CoversClass(TypeAtomKind::class)]
#[CoversClass(TypeResolution::class)]
#[CoversClass(TypeResolutions::class)]
#[CoversClass(TypeResolutionsRecord::class)]
#[CoversClass(MethodTypes::class)]
#[CoversClass(ContextualName::class)]
final class DocumentationTypeResolverTest extends TestCase
{
    #[Test]
    public function resolvesBuiltinAndClassLikeAtomsInTheContextOfTheDeclaration(): void
    {
        $resolver = $this->resolver('Demo\\Child', SymbolKind::Class_, 'Demo\\Base');

        $this->assertNull($resolver->resolve(null));
        $this->assertSame(['expression' => '?int', 'atoms' => [$this->builtin('int')], 'complete' => true], $this->fields($resolver->resolve('?int')));
        $this->assertSame([
            'expression' => '\\Vendor\\Clock|\\Demo\\Local|\\Root\\Item|\\Demo\\Other',
            'atoms' => [
                ['raw' => 'Clock', 'kind' => 'class-like', 'target' => 'Vendor\\Clock'],
                ['raw' => 'Local', 'kind' => 'class-like', 'target' => 'Demo\\Local'],
                ['raw' => '\\Root\\Item', 'kind' => 'class-like', 'target' => 'Root\\Item'],
                ['raw' => 'namespace\\Other', 'kind' => 'class-like', 'target' => 'Demo\\Other'],
            ],
            'complete' => true,
        ], $this->fields($resolver->resolve('Clock|Local|\\Root\\Item|namespace\\Other')));
        $this->assertSame([
            'expression' => '(\\Demo\\Countable&\\Demo\\Traversable)|null',
            'atoms' => [
                ['raw' => 'Countable', 'kind' => 'class-like', 'target' => 'Demo\\Countable'],
                ['raw' => 'Traversable', 'kind' => 'class-like', 'target' => 'Demo\\Traversable'],
                $this->builtin('null'),
            ],
            'complete' => true,
        ], $this->fields($resolver->resolve('(Countable&Traversable)|null')));
        $this->assertSame(['expression' => 'callable', 'atoms' => [$this->builtin('callable')], 'complete' => true], $this->fields($resolver->resolve('callable')));
        $this->assertSame([
            'expression' => 'int|\\Demo\\Child',
            'atoms' => [['raw' => 'INT', 'kind' => 'builtin', 'target' => 'int'], ['raw' => 'SELF', 'kind' => 'contextual', 'target' => 'Demo\\Child']],
            'complete' => true,
        ], $this->fields($resolver->resolve('INT|SELF')), 'PHP takes these names in any case.');
    }

    #[Test]
    public function resolvesSelfAndParentOnlyWhereTheDeclarationNamesThem(): void
    {
        $this->assertSame([
            'expression' => '\\Demo\\Child|\\Demo\\Base|static',
            'atoms' => [
                ['raw' => 'self', 'kind' => 'contextual', 'target' => 'Demo\\Child'],
                ['raw' => 'parent', 'kind' => 'contextual', 'target' => 'Demo\\Base'],
                ['raw' => 'static', 'kind' => 'contextual', 'target' => null],
            ],
            'complete' => false,
        ], $this->fields($this->resolver('Demo\\Child', SymbolKind::Class_, 'Demo\\Base')->resolve('self|parent|static')));
        $this->assertSame([
            'expression' => '\\Demo\\Contract|parent',
            'atoms' => [
                ['raw' => 'self', 'kind' => 'contextual', 'target' => 'Demo\\Contract'],
                ['raw' => 'parent', 'kind' => 'contextual', 'target' => null],
            ],
            'complete' => false,
        ], $this->fields($this->resolver('Demo\\Contract', SymbolKind::Interface, null)->resolve('self|parent')));
        $this->assertSame(
            ['expression' => 'self', 'atoms' => [['raw' => 'self', 'kind' => 'contextual', 'target' => null]], 'complete' => false],
            $this->fields($this->resolver('Demo\\Shared', SymbolKind::Trait, null)->resolve('self')),
        );
    }

    #[Test]
    public function marksATypeWithATokenThatIsNoNativeTypeIncomplete(): void
    {
        $this->assertSame([
            'expression' => 'array<int,string>',
            'atoms' => [$this->builtin('array'), $this->builtin('int'), $this->builtin('string')],
            'complete' => false,
        ], $this->fields($this->resolver('Demo\\Child', SymbolKind::Class_, null)->resolve('array<int, string>')));
    }

    #[Test]
    public function collectsTheTypesOfEachMethodAndMember(): void
    {
        $prefix = new DeclarationPrefix();
        $method = new Method('make', 4, 'function make(Clock $clock, $untyped): self', 'Clock $clock, $untyped', [new Parameter('clock', 0, 4, 'Clock'), new Parameter('untyped', 1, 4, null)], 'self', false, $prefix);
        $typed = new Member(MemberKind::Property, 'size', 5, 'int', $prefix, null, 'public int $size;', null, []);
        $untyped = new Member(MemberKind::Property, 'legacy', 6, null, $prefix, null, 'public $legacy;', null, []);

        $types = $this->resolver('Demo\\Child', SymbolKind::Class_, null)->collect([$method], [$typed, $untyped]);

        $this->assertSame([
            'methods' => [[
                'returnType' => ['expression' => '\\Demo\\Child', 'atoms' => [['raw' => 'self', 'kind' => 'contextual', 'target' => 'Demo\\Child']], 'complete' => true],
                'parameters' => [['expression' => '\\Vendor\\Clock', 'atoms' => [['raw' => 'Clock', 'kind' => 'class-like', 'target' => 'Vendor\\Clock']], 'complete' => true], null],
            ]],
            'members' => [['expression' => 'int', 'atoms' => [$this->builtin('int')], 'complete' => true], null],
        ], TypeResolutionsRecord::fields($types));
    }

    private function resolver(string $owner, SymbolKind $kind, ?string $parent): DocumentationTypeResolver
    {
        return new DocumentationTypeResolver(new DocumentationNamespaceResolver([]), new NamespaceContext('Demo', ['clock' => 'Vendor\\Clock']), $owner, $kind, $parent);
    }

    /** The resolution of one type as `docs:extract` lists it. */
    private function fields(?TypeResolution $type): mixed
    {
        $members = TypeResolutionsRecord::fields(new TypeResolutions(members: [$type]))['members'];
        $this->assertIsArray($members);

        return $members[0];
    }

    /** @return array{raw: string, kind: string, target: string} */
    private function builtin(string $name): array
    {
        return ['raw' => $name, 'kind' => 'builtin', 'target' => $name];
    }
}
