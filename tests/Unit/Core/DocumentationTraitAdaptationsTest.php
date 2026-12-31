<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationTraitAdaptations;
use KaririCode\Devkit\Documentation\ComposedMethod;
use KaririCode\Devkit\Documentation\CompositionProblem;
use KaririCode\Devkit\Documentation\DeclarationPrefix;
use KaririCode\Devkit\Documentation\Method;
use KaririCode\Devkit\Documentation\MethodComposition;
use KaririCode\Devkit\Documentation\MethodCompositionRecord;
use KaririCode\Devkit\Documentation\NamespaceContext;
use KaririCode\Devkit\Documentation\Relationships;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\SymbolKind;
use KaririCode\Devkit\Documentation\TraitAdaptation;
use KaririCode\Devkit\Documentation\TraitAlias;
use KaririCode\Devkit\Documentation\TypeResolutions;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationTraitAdaptations::class)]
#[CoversClass(ComposedMethod::class)]
#[CoversClass(MethodCompositionRecord::class)]
#[CoversClass(TraitAdaptation::class)]
#[CoversClass(TraitAlias::class)]
final class DocumentationTraitAdaptationsTest extends TestCase
{
    /**
     * @param array<string, array<string, mixed>>|CompositionProblem $expected The methods by lower-case name, as `docs:extract` lists them, or why there are none
     */
    #[Test]
    #[DataProvider('adaptations')]
    public function selectsTheMethodsThatTheAdaptationsLeave(?string $block, array|CompositionProblem $expected): void
    {
        $work = $this->trait('Work');
        $rival = $this->trait('Rival');
        $candidates = [
            'demo\\work' => ['work' => $this->method($work, 'work', 3), 'nested' => $this->method($work, 'nested', 4)],
            'demo\\rival' => ['work' => $this->method($rival, 'work', 7)],
        ];
        $own = ['own' => $this->method($this->trait('User'), 'own', 10)];

        $selection = new DocumentationTraitAdaptations(new NamespaceContext('Demo'))->select($candidates, $block, $own);
        if (! $selection instanceof CompositionProblem) {
            $methods = MethodCompositionRecord::fields(new MethodComposition('Demo\\User', $selection, []))['methods'];
            $this->assertIsArray($methods);
            $selection = array_combine(array_keys($selection), $methods);
        }

        $this->assertSame($expected, $selection);
    }

    /** @return iterable<string, array{?string, array<string, array<string, mixed>>|CompositionProblem}> */
    public static function adaptations(): iterable
    {
        $entry = static fn(string $owner, string $name, int $line, array $changes = []): array => [
            'name' => $name, 'declaredName' => $name, 'owner' => 'Demo\\' . $owner, 'path' => 'src/Traits.php', 'sha256' => hash('sha256', 'source'), 'line' => $line,
            'visibility' => 'public', 'abstract' => false, 'final' => false, 'static' => false, 'origin' => 'declared', ...$changes,
        ];
        $trait = ['origin' => 'trait'];
        $work = $entry('Work', 'work', 3, $trait);
        $nested = $entry('Work', 'nested', 4, $trait);
        $unresolved = CompositionProblem::TraitAliasUnresolved;

        yield 'two traits with the same method' => [null, CompositionProblem::TraitMethodCollision];
        yield 'a statement that is no adaptation' => ['{ Work::work; }', CompositionProblem::TraitAdaptationUnsupported];
        yield 'a precedence without its trait' => ['{ work insteadof Rival; }', CompositionProblem::TraitPrecedenceUnresolved];
        yield 'a precedence over a trait without the method' => ['{ Work::nested insteadof Rival; }', CompositionProblem::TraitPrecedenceUnresolved];
        yield 'a precedence of a trait over itself' => ['{ Work::work insteadof Work; }', CompositionProblem::TraitPrecedenceUnresolved];
        yield 'an alias of a method that two traits provide' => ['{ work as alternate; }', $unresolved];
        yield 'an alias of a missing method' => ['{ Work::missing as other; }', $unresolved];
        yield 'a visibility change' => ['{ Work::work insteadof Rival; nested as private; }', ['work' => $work, 'nested' => $entry('Work', 'nested', 4, ['visibility' => 'private', ...$trait])]];
        yield 'a second change of the same method' => ['{ Work::nested as private; Work::nested as protected; }', $unresolved];
        yield 'a change of an excluded method' => ['{ Work::work insteadof Rival; Rival::work as protected; }', $unresolved];
        yield 'a final and protected alias' => ['{ Work::work insteadof Rival; Work::work as final protected alt; }', ['work' => $work, 'nested' => $nested, 'alt' => $entry('Work', 'work', 3, ['name' => 'alt', 'visibility' => 'protected', 'final' => true, ...$trait])]];
        yield 'a repeated visibility' => ['{ Work::work insteadof Rival; Work::work as protected protected alt; }', $unresolved];
        yield 'an unchanged visibility' => ['{ Work::work insteadof Rival; Work::work as public; }', ['work' => $work, 'nested' => $nested]];
        yield 'an alias of two words' => ['{ Work::work insteadof Rival; Work::work as alt extra; }', $unresolved];
        yield 'a modifier after the alias' => ['{ Work::work insteadof Rival; Work::work as alt final; }', $unresolved];
        yield 'an alias named after the method' => ['{ Work::work insteadof Rival; Work::work as Work; }', $unresolved];
        yield 'an alias taken twice' => ['{ Work::work insteadof Rival; Work::work as alt; Work::nested as ALT; }', $unresolved];
        yield 'a final change' => ['{ Work::work insteadof Rival; Work::work as final; }', ['work' => $entry('Work', 'work', 3, ['final' => true, ...$trait]), 'nested' => $nested]];
        yield 'a repeated final' => ['{ Work::work insteadof Rival; Work::work as final final; }', $unresolved];
        yield 'an alias of an excluded method and one the class declares' => ['{ Work::work insteadof Rival; Rival::work as protected alternate; nested as Own; }', ['work' => $work, 'nested' => $nested, 'alternate' => $entry('Rival', 'work', 7, ['name' => 'alternate', 'visibility' => 'protected', ...$trait])]];
        yield 'modifiers and an alias in another case' => ['{ Work::work insteadof Rival; Rival::work as PRIVATE Final Alternate; }', ['work' => $work, 'nested' => $nested, 'alternate' => $entry('Rival', 'work', 7, ['name' => 'Alternate', 'visibility' => 'private', 'final' => true, ...$trait])]];
    }

    private function trait(string $name): Symbol
    {
        return new Symbol(
            name: 'Demo\\' . $name,
            kind: SymbolKind::Trait,
            source: new Source('src/Traits.php', SourceRole::Implementation, Sha256::of('source')),
            line: 1,
            prefix: new DeclarationPrefix(),
            methods: [],
            members: [],
            relationships: new Relationships(),
            resolved: new Relationships(),
            context: new NamespaceContext('Demo'),
            types: new TypeResolutions(),
        );
    }

    private function method(Symbol $owner, string $name, int $line): ComposedMethod
    {
        return ComposedMethod::declared(new Method($name, $line, 'function ' . $name . '()', '', [], null, false, new DeclarationPrefix()), $owner);
    }
}
