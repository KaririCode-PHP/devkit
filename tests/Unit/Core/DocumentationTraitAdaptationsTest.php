<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationTraitAdaptations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationTraitAdaptations::class)]
final class DocumentationTraitAdaptationsTest extends TestCase
{
    /**
     * @param array<string, array<string, array<string, mixed>>> $candidates
     * @param array<string, array<string, mixed>> $own
     * @param array{methods: array<string, array<string, mixed>>, reason: ?string} $expected
     */
    #[Test]
    #[DataProvider('adaptations')]
    public function selectsTheMethodsThatTheAdaptationsLeave(array $candidates, array $own, ?string $block, array $expected): void
    {
        $adaptations = new DocumentationTraitAdaptations(['namespace' => 'Demo', 'imports' => []]);

        $this->assertSame($expected, $adaptations->select($candidates, $block, $own));
    }

    /** @return iterable<string, array{array<string, array<string, array<string, mixed>>>, array<string, array<string, mixed>>, ?string, array{methods: array<string, array<string, mixed>>, reason: ?string}}> */
    public static function adaptations(): iterable
    {
        $entry = static fn (string $owner, string $name, int $line, array $changes = []): array => [
            'name' => $name, 'declaredName' => $name, 'owner' => 'Demo\\' . $owner, 'path' => 'src/Traits.php', 'sha256' => 'digest', 'line' => $line,
            'visibility' => 'public', 'abstract' => false, 'final' => false, 'static' => false, 'origin' => 'declared', ...$changes,
        ];
        $candidates = [
            'demo\\work' => ['work' => $entry('Work', 'work', 3), 'nested' => $entry('Work', 'nested', 4)],
            'demo\\rival' => ['work' => $entry('Rival', 'work', 7)],
        ];
        $own = ['own' => $entry('User', 'own', 10)];
        $trait = ['origin' => 'trait'];
        $work = $entry('Work', 'work', 3, $trait);
        $nested = $entry('Work', 'nested', 4, $trait);
        $unresolved = ['methods' => [], 'reason' => 'trait-alias-unresolved'];
        $cases = [
            'two traits with the same method' => [null, ['methods' => [], 'reason' => 'trait-method-collision']],
            'a statement that is no adaptation' => ['{ Work::work; }', ['methods' => [], 'reason' => 'trait-adaptation-unsupported']],
            'a precedence without its trait' => ['{ work insteadof Rival; }', ['methods' => [], 'reason' => 'trait-precedence-unresolved']],
            'a precedence over a trait without the method' => ['{ Work::nested insteadof Rival; }', ['methods' => [], 'reason' => 'trait-precedence-unresolved']],
            'a precedence of a trait over itself' => ['{ Work::work insteadof Work; }', ['methods' => [], 'reason' => 'trait-precedence-unresolved']],
            'an alias of a method that two traits provide' => ['{ work as alternate; }', $unresolved],
            'an alias of a missing method' => ['{ Work::missing as other; }', $unresolved],
            'a visibility change' => ['{ Work::work insteadof Rival; nested as private; }', ['methods' => ['work' => $work, 'nested' => $entry('Work', 'nested', 4, ['visibility' => 'private', ...$trait])], 'reason' => null]],
            'a second change of the same method' => ['{ Work::nested as private; Work::nested as protected; }', $unresolved],
            'a change of an excluded method' => ['{ Work::work insteadof Rival; Rival::work as protected; }', $unresolved],
            'a final and protected alias' => ['{ Work::work insteadof Rival; Work::work as final protected alt; }', ['methods' => ['work' => $work, 'nested' => $nested, 'alt' => $entry('Work', 'work', 3, ['name' => 'alt', 'visibility' => 'protected', 'final' => true, ...$trait])], 'reason' => null]],
            'a repeated visibility' => ['{ Work::work insteadof Rival; Work::work as protected protected alt; }', $unresolved],
            'an unchanged visibility' => ['{ Work::work insteadof Rival; Work::work as public; }', ['methods' => ['work' => $work, 'nested' => $nested], 'reason' => null]],
            'an alias of two words' => ['{ Work::work insteadof Rival; Work::work as alt extra; }', $unresolved],
            'an alias named after the method' => ['{ Work::work insteadof Rival; Work::work as Work; }', $unresolved],
            'an alias taken twice' => ['{ Work::work insteadof Rival; Work::work as alt; Work::nested as ALT; }', $unresolved],
            'a final change' => ['{ Work::work insteadof Rival; Work::work as final; }', ['methods' => ['work' => $entry('Work', 'work', 3, ['final' => true, ...$trait]), 'nested' => $nested], 'reason' => null]],
            'a repeated final' => ['{ Work::work insteadof Rival; Work::work as final final; }', $unresolved],
            'an alias of an excluded method and one the class declares' => ['{ Work::work insteadof Rival; Rival::work as protected alternate; nested as Own; }', ['methods' => ['work' => $work, 'nested' => $nested, 'alternate' => $entry('Rival', 'work', 7, ['name' => 'alternate', 'visibility' => 'protected', ...$trait])], 'reason' => null]],
            'modifiers and an alias in another case' => ['{ Work::work insteadof Rival; Rival::work as PRIVATE Final Alternate; }', ['methods' => ['work' => $work, 'nested' => $nested, 'alternate' => $entry('Rival', 'work', 7, ['name' => 'Alternate', 'visibility' => 'private', 'final' => true, ...$trait])], 'reason' => null]],
        ];
        foreach ($cases as $name => [$block, $expected]) {
            yield $name => [$candidates, $own, $block, $expected];
        }
    }
}
