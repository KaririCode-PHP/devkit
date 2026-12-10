<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationNamespaceResolver;
use KaririCode\Devkit\Core\DocumentationTypeResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationTypeResolver::class)]
final class DocumentationTypeResolverTest extends TestCase
{
    private const array CONTEXT = ['namespace' => 'Demo', 'imports' => ['clock' => 'Vendor\\Clock']];

    #[Test]
    public function resolvesBuiltinAndClassLikeAtomsInTheContextOfTheDeclaration(): void
    {
        $resolver = $this->resolver('Demo\\Child', 'class', 'Demo\\Base');

        $this->assertNull($resolver->resolve(null));
        $this->assertSame(['expression' => '?int', 'atoms' => [$this->builtin('int')], 'complete' => true], $resolver->resolve('?int'));
        $this->assertSame([
            'expression' => '\\Vendor\\Clock|\\Demo\\Local|\\Root\\Item|\\Demo\\Other',
            'atoms' => [
                ['raw' => 'Clock', 'kind' => 'class-like', 'target' => 'Vendor\\Clock'],
                ['raw' => 'Local', 'kind' => 'class-like', 'target' => 'Demo\\Local'],
                ['raw' => '\\Root\\Item', 'kind' => 'class-like', 'target' => 'Root\\Item'],
                ['raw' => 'namespace\\Other', 'kind' => 'class-like', 'target' => 'Demo\\Other'],
            ],
            'complete' => true,
        ], $resolver->resolve('Clock|Local|\\Root\\Item|namespace\\Other'));
        $this->assertSame([
            'expression' => '(\\Demo\\Countable&\\Demo\\Traversable)|null',
            'atoms' => [
                ['raw' => 'Countable', 'kind' => 'class-like', 'target' => 'Demo\\Countable'],
                ['raw' => 'Traversable', 'kind' => 'class-like', 'target' => 'Demo\\Traversable'],
                $this->builtin('null'),
            ],
            'complete' => true,
        ], $resolver->resolve('(Countable&Traversable)|null'));
        $this->assertSame(['expression' => 'callable', 'atoms' => [$this->builtin('callable')], 'complete' => true], $resolver->resolve('callable'));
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
        ], $this->resolver('Demo\\Child', 'class', 'Demo\\Base')->resolve('self|parent|static'));
        $this->assertSame([
            'expression' => '\\Demo\\Contract|parent',
            'atoms' => [
                ['raw' => 'self', 'kind' => 'contextual', 'target' => 'Demo\\Contract'],
                ['raw' => 'parent', 'kind' => 'contextual', 'target' => null],
            ],
            'complete' => false,
        ], $this->resolver('Demo\\Contract', 'interface', null)->resolve('self|parent'));
        $this->assertSame(
            ['expression' => 'self', 'atoms' => [['raw' => 'self', 'kind' => 'contextual', 'target' => null]], 'complete' => false],
            $this->resolver('Demo\\Shared', 'trait', null)->resolve('self'),
        );
    }

    #[Test]
    public function marksATypeWithATokenThatIsNoNativeTypeIncomplete(): void
    {
        $this->assertSame([
            'expression' => 'array<int,string>',
            'atoms' => [$this->builtin('array'), $this->builtin('int'), $this->builtin('string')],
            'complete' => false,
        ], $this->resolver('Demo\\Child', 'class', null)->resolve('array<int, string>'));
    }

    #[Test]
    public function collectsTheTypesOfEachMethodAndMember(): void
    {
        $method = ['returnType' => 'self', 'parameterDetails' => [['type' => 'Clock'], ['type' => null]]];
        $member = ['type' => 'int'];

        // Only the types are read: the rest of each method and member does not matter here.
        $types = $this->resolver('Demo\\Child', 'class', null)->collect([$method], [$member, ['type' => null]]);

        $this->assertSame([
            'methods' => [[
                'returnType' => ['expression' => '\\Demo\\Child', 'atoms' => [['raw' => 'self', 'kind' => 'contextual', 'target' => 'Demo\\Child']], 'complete' => true],
                'parameters' => [['expression' => '\\Vendor\\Clock', 'atoms' => [['raw' => 'Clock', 'kind' => 'class-like', 'target' => 'Vendor\\Clock']], 'complete' => true], null],
            ]],
            'members' => [['expression' => 'int', 'atoms' => [$this->builtin('int')], 'complete' => true], null],
        ], $types);
    }

    private function resolver(string $owner, string $kind, ?string $parent): DocumentationTypeResolver
    {
        return new DocumentationTypeResolver(new DocumentationNamespaceResolver([]), self::CONTEXT, $owner, $kind, $parent);
    }

    /** @return array{raw: string, kind: string, target: string} */
    private function builtin(string $name): array
    {
        return ['raw' => $name, 'kind' => 'builtin', 'target' => $name];
    }
}
