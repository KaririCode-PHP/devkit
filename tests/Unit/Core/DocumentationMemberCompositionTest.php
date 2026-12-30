<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationMemberComposition;
use KaririCode\Devkit\Core\DocumentationSymbols;
use KaririCode\Devkit\Documentation\ComposedMember;
use KaririCode\Devkit\Documentation\MemberComposition;
use KaririCode\Devkit\Documentation\MemberCompositionIssue;
use KaririCode\Devkit\Documentation\MemberCompositionProblem;
use KaririCode\Devkit\Documentation\MemberCompositionRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationMemberComposition::class)]
#[CoversClass(ComposedMember::class)]
#[CoversClass(MemberComposition::class)]
#[CoversClass(MemberCompositionRecord::class)]
#[CoversClass(MemberCompositionIssue::class)]
#[CoversClass(MemberCompositionProblem::class)]
final class DocumentationMemberCompositionTest extends DocumentationProjectTestCase
{
    #[Test]
    public function selectsInheritedMembersOnlyAlongAResolvedClassChain(): void
    {
        $this->write('src/Members.php', <<<'PHP'
            <?php
            namespace Demo;

            class Root { public const ROOT = 1; private int $hidden = 0; protected int $kept = 0; }
            class Middle extends Root { public int $kept = 1; public int $middle = 2; }
            class Leaf extends Middle { public const ROOT = 2; }
            class Orphan extends \Vendor\Missing { public int $own = 1; }
            class Cyclic extends Loop { public int $a = 1; }
            class Loop extends Cyclic { public int $b = 1; }
            class FromInterface extends Contract { public int $c = 1; }
            interface Contract { public const C = 1; }
            interface Child extends Contract {}
            class Implementer implements Contract { public int $d = 1; }
            trait Shared { public int $t = 1; }
            class User { use Shared; public int $u = 1; }
            class Sub extends User { public int $s = 1; }
            class Twin {}
            class Heir extends Twin { public int $h = 1; }
            class Namesakes { public const same = 1; public int $same = 1; }

            PHP);
        $this->write('src/Other.php', "<?php\nnamespace Demo;\n\nclass TWIN { public int \$w = 1; }\n");
        $sha256 = ['src/Members.php' => hash_file('sha256', $this->root . '/src/Members.php'), 'src/Other.php' => hash_file('sha256', $this->root . '/src/Other.php')];
        $entry = static fn(string $kind, string $name, string $owner, int $line, string $visibility, string $origin, string $path = 'src/Members.php'): array => [
            'kind' => $kind, 'name' => $name, 'owner' => 'Demo\\' . $owner, 'path' => $path, 'sha256' => $sha256[$path], 'line' => $line, 'visibility' => $visibility, 'origin' => $origin,
        ];
        $report = static fn(string $name, array $members, ?string $issue = null): array => [
            'name' => 'Demo\\' . $name, 'members' => $members, 'issues' => null === $issue ? [] : [$issue], 'complete' => null === $issue,
        ];

        $this->assertSame([
            $report('Root', [
                $entry('constant', 'ROOT', 'Root', 4, 'public', 'declared'),
                $entry('property', 'hidden', 'Root', 4, 'private', 'declared'),
                $entry('property', 'kept', 'Root', 4, 'protected', 'declared'),
            ]),
            $report('Middle', [
                $entry('constant', 'ROOT', 'Root', 4, 'public', 'inherited'),
                $entry('property', 'kept', 'Middle', 5, 'public', 'declared'),
                $entry('property', 'middle', 'Middle', 5, 'public', 'declared'),
            ]),
            $report('Leaf', [
                $entry('constant', 'ROOT', 'Leaf', 6, 'public', 'declared'),
                $entry('property', 'kept', 'Middle', 5, 'public', 'inherited'),
                $entry('property', 'middle', 'Middle', 5, 'public', 'inherited'),
            ]),
            $report('Orphan', [$entry('property', 'own', 'Orphan', 7, 'public', 'declared')], 'parent-unresolved: Vendor\\Missing'),
            $report('Cyclic', [$entry('property', 'a', 'Cyclic', 8, 'public', 'declared')], 'cycle-or-ambiguous: Demo\\Cyclic'),
            $report('Loop', [$entry('property', 'b', 'Loop', 9, 'public', 'declared')], 'cycle-or-ambiguous: Demo\\Loop'),
            $report('FromInterface', [$entry('property', 'c', 'FromInterface', 10, 'public', 'declared')], 'parent-unresolved: Demo\\Contract'),
            $report('Contract', [$entry('constant', 'C', 'Contract', 11, 'public', 'declared')]),
            $report('Child', [], 'trait-or-interface-members-unresolved: Demo\\Child'),
            $report('Implementer', [$entry('property', 'd', 'Implementer', 13, 'public', 'declared')], 'trait-or-interface-members-unresolved: Demo\\Implementer'),
            $report('Shared', [$entry('property', 't', 'Shared', 14, 'public', 'declared')]),
            $report('User', [$entry('property', 'u', 'User', 15, 'public', 'declared')], 'trait-or-interface-members-unresolved: Demo\\User'),
            $report('Sub', [$entry('property', 's', 'Sub', 16, 'public', 'declared')], 'trait-or-interface-members-unresolved: Demo\\User'),
            $report('Twin', [], 'cycle-or-ambiguous: Demo\\Twin'),
            $report('Heir', [$entry('property', 'h', 'Heir', 18, 'public', 'declared')], 'parent-unresolved: Demo\\Twin'),
            $report('Namesakes', [$entry('constant', 'same', 'Namesakes', 19, 'public', 'declared'), $entry('property', 'same', 'Namesakes', 19, 'public', 'declared')]),
            $report('TWIN', [$entry('property', 'w', 'TWIN', 4, 'public', 'declared', 'src/Other.php')], 'cycle-or-ambiguous: Demo\\TWIN'),
        ], array_map(MemberCompositionRecord::fields(...), new DocumentationMemberComposition()->build(new DocumentationSymbols()->extract($this->root)->symbols)));
    }
}
