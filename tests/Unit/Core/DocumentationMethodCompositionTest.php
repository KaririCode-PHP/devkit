<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationMethodComposition;
use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Documentation\ComposedMethod;
use KaririCode\Devkit\Documentation\CompositionIssue;
use KaririCode\Devkit\Documentation\CompositionProblem;
use KaririCode\Devkit\Documentation\MethodComposition;
use KaririCode\Devkit\Documentation\MethodCompositionRecord;
use KaririCode\Devkit\Documentation\SymbolIndex;
use KaririCode\Devkit\Documentation\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationMethodComposition::class)]
#[CoversClass(ComposedMethod::class)]
#[CoversClass(CompositionIssue::class)]
#[CoversClass(CompositionProblem::class)]
#[CoversClass(MethodComposition::class)]
#[CoversClass(MethodCompositionRecord::class)]
#[CoversClass(SymbolIndex::class)]
#[CoversClass(Visibility::class)]
final class DocumentationMethodCompositionTest extends DocumentationProjectTestCase
{
    #[Test]
    public function composesMethodsOnlyWhenEveryDependencyAndRuleIsCertain(): void
    {
        $this->write('src/Methods.php', <<<'PHP'
            <?php
            namespace Demo;

            interface Readable { public function read(): string; }
            interface Writable { public function read(): string; public function write(): void; }
            interface Stream extends Readable, Writable {}
            abstract class Base
            {
                final public function locked(): void {}
                public function open(): void {}
                protected function guard(): void {}
                public static function make(): static {}
                public function __construct() {}
                abstract public function run(): void;
                private function secret(): void {}
            }
            class Child extends Base
            {
                public function locked(): void {}
                protected function open(): void {}
                private function guard(): void {}
                public function make(): static {}
                private function __construct() {}
                public function run(): void {}
            }
            trait Runner { abstract public function run(): void; public function help(): void {} }
            class Runs extends Base { use Runner; }
            trait First { public function go(): void {} }
            trait Second { public function go(): void {} }
            class Both { use First; use Second; }
            class Mixed { use First, Second; }
            class Wrong extends Readable {}
            class Outside extends \Vendor\Base {}
            class Loop1 extends Loop2 {}
            class Loop2 extends Loop1 {}
            class Twin {}
            class FromTwin extends Twin {}
            class Simple extends Child {}
            class Good extends Base { public function run(): void {} }
            class WithTrait { use First; public function stay(): void {} }
            abstract class Factory { abstract public function __construct(); }
            class Made extends Factory { protected function __construct() {} }
            trait Locker { public function locked(): void {} }
            class Relock extends Base { use Locker; public function run(): void {} }

            PHP);
        $this->write('src/Other.php', "<?php\nnamespace Demo;\n\nclass TWIN {}\n");
        $sha256 = hash_file('sha256', $this->root . '/src/Methods.php');
        $entry = static fn(string $name, string $owner, int $line, string $visibility, bool $abstract, bool $final, bool $static, string $origin): array => [
            'name' => $name, 'declaredName' => $name, 'owner' => 'Demo\\' . $owner, 'path' => 'src/Methods.php', 'sha256' => $sha256, 'line' => $line,
            'visibility' => $visibility, 'abstract' => $abstract, 'final' => $final, 'static' => $static, 'origin' => $origin,
        ];
        $issue = static fn(string $owner, string $target, string $reason): array => ['owner' => 'Demo\\' . $owner, 'target' => $target, 'reason' => $reason];
        $composition = static fn(string $name, array $methods, array $issues = []): array => [
            'name' => 'Demo\\' . $name, 'methods' => $methods, 'issues' => $issues, 'complete' => [] === $issues,
        ];
        $base = [
            $entry('locked', 'Base', 9, 'public', false, true, false, 'declared'),
            $entry('open', 'Base', 10, 'public', false, false, false, 'declared'),
            $entry('guard', 'Base', 11, 'protected', false, false, false, 'declared'),
            $entry('make', 'Base', 12, 'public', false, false, true, 'declared'),
            $entry('__construct', 'Base', 13, 'public', false, false, false, 'declared'),
            $entry('run', 'Base', 14, 'public', true, false, false, 'declared'),
            $entry('secret', 'Base', 15, 'private', false, false, false, 'declared'),
        ];
        $child = [
            $issue('Child', 'locked', 'final-parent-override'),
            $issue('Child', 'open', 'reduced-parent-visibility'),
            $issue('Child', 'guard', 'reduced-parent-visibility'),
            $issue('Child', 'make', 'changed-parent-static'),
        ];
        $inherited = array_map(static fn(array $method): array => [...$method, 'origin' => 'inherited'], \array_slice($base, 0, 5));

        $this->assertSame([
            $composition('Readable', [$entry('read', 'Readable', 4, 'public', true, false, false, 'declared')]),
            $composition('Writable', [
                $entry('read', 'Writable', 5, 'public', true, false, false, 'declared'),
                $entry('write', 'Writable', 5, 'public', true, false, false, 'declared'),
            ]),
            $composition('Stream', [], [$issue('Stream', 'read', 'multiple-interface-declarations')]),
            $composition('Base', $base),
            $composition('Child', [
                $entry('locked', 'Child', 19, 'public', false, false, false, 'declared'),
                $entry('open', 'Child', 20, 'protected', false, false, false, 'declared'),
                $entry('guard', 'Child', 21, 'private', false, false, false, 'declared'),
                $entry('make', 'Child', 22, 'public', false, false, false, 'declared'),
                $entry('__construct', 'Child', 23, 'private', false, false, false, 'declared'),
                $entry('run', 'Child', 24, 'public', false, false, false, 'declared'),
            ], $child),
            $composition('Runner', [
                $entry('run', 'Runner', 26, 'public', true, false, false, 'declared'),
                $entry('help', 'Runner', 26, 'public', false, false, false, 'declared'),
            ]),
            $composition('Runs', [], [$issue('Runs', 'run', 'abstract-trait-parent-interaction')]),
            $composition('First', [$entry('go', 'First', 28, 'public', false, false, false, 'declared')]),
            $composition('Second', [$entry('go', 'Second', 29, 'public', false, false, false, 'declared')]),
            $composition('Both', [], [$issue('Both', 'go', 'trait-method-collision')]),
            $composition('Mixed', [], [$issue('Mixed', 'Demo\\First, Demo\\Second', 'trait-method-collision')]),
            $composition('Wrong', [], [$issue('Wrong', 'Demo\\Readable', 'kind-mismatch')]),
            $composition('Outside', [], [$issue('Outside', 'Vendor\\Base', 'outside-inventory')]),
            $composition('Loop1', [], [$issue('Loop1', 'Demo\\Loop1', 'cycle')]),
            $composition('Loop2', [], [$issue('Loop2', 'Demo\\Loop2', 'cycle')]),
            $composition('Twin', [], [$issue('Twin', 'Demo\\Twin', 'ambiguous')]),
            $composition('FromTwin', [], [$issue('FromTwin', 'Demo\\Twin', 'ambiguous')]),
            $composition('Simple', [], $child),
            $composition('Good', [...$inherited, $entry('run', 'Good', 39, 'public', false, false, false, 'declared')]),
            $composition('WithTrait', [
                $entry('go', 'First', 28, 'public', false, false, false, 'trait'),
                $entry('stay', 'WithTrait', 40, 'public', false, false, false, 'declared'),
            ]),
            $composition('Factory', [$entry('__construct', 'Factory', 41, 'public', true, false, false, 'declared')]),
            $composition('Made', [$entry('__construct', 'Made', 42, 'protected', false, false, false, 'declared')], [$issue('Made', '__construct', 'reduced-parent-visibility')]),
            $composition('Locker', [$entry('locked', 'Locker', 43, 'public', false, false, false, 'declared')]),
            $composition('Relock', [$entry('run', 'Relock', 44, 'public', false, false, false, 'declared')], [$issue('Relock', 'locked', 'final-parent-override')]),
            $composition('TWIN', [], [$issue('TWIN', 'Demo\\TWIN', 'ambiguous')]),
        ], array_map(MethodCompositionRecord::fields(...), new DocumentationMethodComposition()->build(new DocumentationSymbols()->extract($this->root)->symbols)));
    }
}
