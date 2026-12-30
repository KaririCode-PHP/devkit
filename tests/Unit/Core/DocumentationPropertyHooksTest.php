<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationPropertyHooks;
use KaririCode\Devkit\Documentation\PropertyHook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationPropertyHooks::class)]
#[CoversClass(PropertyHook::class)]
final class DocumentationPropertyHooksTest extends TestCase
{
    /** @param list<array{string, string, string, bool, bool}> $hooks */
    #[Test]
    #[DataProvider('blocks')]
    public function readsTheHeaderOfEachHook(?string $block, array $hooks): void
    {
        $this->assertSame($hooks, array_map(
            static fn(PropertyHook $hook): array => [$hook->kind->value, $hook->signature, $hook->body->value, $hook->final, $hook->returnsByReference],
            new DocumentationPropertyHooks()->extract($block),
        ));
    }

    /** @return iterable<string, array{?string, list<array{string, string, string, bool, bool}>}> */
    public static function blocks(): iterable
    {
        yield 'no hooks' => [null, []];
        yield 'an expression and a block' => ['{ get => $this->label; set { $this->label = $value; } }', [
            ['get', 'get', 'expression', false, false],
            ['set', 'set', 'block', false, false],
        ]];
        yield 'abstract hooks' => ['{ get; set; }', [
            ['get', 'get', 'abstract', false, false],
            ['set', 'set', 'abstract', false, false],
        ]];
        yield 'final and by-reference hooks' => ['{ final get { return $this->value; } &get => $this->items; }', [
            ['get', 'final get', 'block', true, false],
            ['get', '&get', 'expression', false, true],
        ]];
        yield 'a parameter list in upper case' => ['{ FINAL SET(string $value) { $this->value = strtolower($value); } }', [
            ['set', 'FINAL SET(string $value)', 'block', true, false],
        ]];
        yield 'an attribute and both modifiers' => ['{ #[Example] get => [1, 2]; final &set; }', [
            ['get', '#[Example] get', 'expression', false, false],
            ['set', 'final &set', 'abstract', true, true],
        ]];
        yield 'a body without a hook name' => ['{ => 1; }', []];
        yield 'nested braces in an expression' => ['{ get => match (true) { default => 1 }; set => $value; }', [
            ['get', 'get', 'expression', false, false],
            ['set', 'set', 'expression', false, false],
        ]];
        // Code that does not parse: the expression runs to the end of the block.
        yield 'an expression without its semicolon' => ['{ get => $this->label }', [
            ['get', 'get', 'expression', false, false],
        ]];
    }
}
