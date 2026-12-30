<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\SymbolRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationSymbols::class)]
#[CoversClass(Symbol::class)]
#[CoversClass(SymbolRecord::class)]
final class DocumentationSymbolsTest extends DocumentationProjectTestCase
{
    #[Test]
    public function inventoriesEachNamedDeclarationInItsNamespace(): void
    {
        $this->write('src/Global.php', <<<'PHP'
            <?php
            use Vendor\Base;

            /** Global. */
            final class /** Name. */ Plain extends Base
            {
                public function make(): object { return new class {}; }
                public function name(): string { return self::class; }
                public function up(): parent {}
            }

            PHP);
        $this->write('src/Kinds.php', <<<'PHP'
            <?php
            namespace Demo;

            interface Contract {}
            trait Shared {}
            enum State: string { case Ready = 'ready'; }
            abstract class Child extends \Plain implements Contract { public function up(): parent {} }
            class Orphan { public function up(): parent {} }

            PHP);
        $symbols = [];
        foreach (array_map(SymbolRecord::fields(...), new DocumentationSymbols()->extract($this->root)->symbols) as $symbol) {
            $symbols[] = [
                $symbol['name'],
                $symbol['kind'],
                $symbol['path'],
                $symbol['line'],
                $symbol['modifiers'],
                $symbol['phpDoc'],
                $symbol['namespaceContext'],
                $symbol['resolvedRelationships'],
                array_map(static fn(array $method): array => $method['returnType']['atoms'] ?? [], $symbol['typeResolutions']['methods']),
            ];
        }
        $none = ['extends' => [], 'implements' => [], 'traitUses' => []];
        $demo = ['namespace' => 'Demo', 'imports' => []];
        $parent = static fn(?string $target): array => [['raw' => 'parent', 'kind' => 'contextual', 'target' => $target]];

        $this->assertSame([
            ['Plain', 'class', 'src/Global.php', 5, ['final'], '/** Global. */', ['namespace' => '', 'imports' => ['base' => 'Vendor\\Base']], [...$none, 'extends' => ['Vendor\\Base']], [
                [['raw' => 'object', 'kind' => 'builtin', 'target' => 'object']],
                [['raw' => 'string', 'kind' => 'builtin', 'target' => 'string']],
                $parent('Vendor\\Base'),
            ]],
            ['Demo\\Contract', 'interface', 'src/Kinds.php', 4, [], null, $demo, $none, []],
            ['Demo\\Shared', 'trait', 'src/Kinds.php', 5, [], null, $demo, $none, []],
            ['Demo\\State', 'enum', 'src/Kinds.php', 6, [], null, $demo, $none, []],
            ['Demo\\Child', 'class', 'src/Kinds.php', 7, ['abstract'], null, $demo, [...$none, 'extends' => ['Plain'], 'implements' => ['Demo\\Contract']], [$parent('Plain')]],
            ['Demo\\Orphan', 'class', 'src/Kinds.php', 8, [], null, $demo, $none, [$parent(null)]],
        ], $symbols);
    }
}
