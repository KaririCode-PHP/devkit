<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\ComposedMember;
use KaririCode\Devkit\Documentation\MemberComposition;
use KaririCode\Devkit\Documentation\MemberCompositionIssue;
use KaririCode\Devkit\Documentation\MemberCompositionProblem;
use KaririCode\Devkit\Documentation\Origin;
use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\SymbolIndex;
use KaririCode\Devkit\Documentation\SymbolKind;
use KaririCode\Devkit\Documentation\Visibility;

/**
 * Works out which properties, constants and enum cases each PHP type of a project has: its own and those of its parent
 * classes. What a trait or an interface brings is not resolved: a type that has either, itself or through a parent, is
 * listed with its own members only, and the reason.
 *
 * @internal
 */
final class DocumentationMemberComposition
{
    /**
     * @param list<Symbol> $symbols
     * @return list<MemberComposition>
     */
    public function build(array $symbols): array
    {
        $scope = new DocumentationCompositionScope(new SymbolIndex($symbols));

        return array_map(fn(Symbol $symbol): MemberComposition => $this->compose($symbol, $scope), $symbols);
    }

    private function compose(Symbol $symbol, DocumentationCompositionScope $scope): MemberComposition
    {
        $issues = [];
        $selected = $this->select($symbol, $scope, $issues);

        return new MemberComposition($symbol->name, array_values([] === $issues ? $selected : $this->declared($symbol)), $issues);
    }

    /**
     * @param list<MemberCompositionIssue> $issues
     * @return array<string, ComposedMember>
     */
    private function select(Symbol $symbol, DocumentationCompositionScope $scope, array &$issues): array
    {
        $key = strtolower($symbol->name);
        if (isset($scope->active[$key]) || 1 !== \count($scope->index->named($symbol->name))) {
            $issues[] = new MemberCompositionIssue(MemberCompositionProblem::CycleOrAmbiguous, $symbol->name);

            return [];
        }

        $own = $this->declared($symbol);
        if ($this->hasTraitOrInterfaceMembers($symbol)) {
            $issues[] = new MemberCompositionIssue(MemberCompositionProblem::TraitOrInterfaceMembers, $symbol->name);

            return $own;
        }

        $scope = $scope->enter($key);
        $selected = [];
        foreach ($symbol->resolved->extends as $target) {
            $parent = $scope->index->find($target, SymbolKind::Class_);
            if (! $parent instanceof Symbol) {
                $issues[] = new MemberCompositionIssue(MemberCompositionProblem::UnresolvedParent, $target);

                continue;
            }
            $selected = array_replace($selected, $this->inherited($this->select($parent, $scope, $issues)));
        }

        return array_replace($selected, $own);
    }

    /**
     * Whether the declaration may take members from a trait or an interface, which this selection does not
     * resolve: it uses a trait, implements an interface or is an interface that extends another.
     */
    private function hasTraitOrInterfaceMembers(Symbol $symbol): bool
    {
        return [] !== $symbol->resolved->traitUses || [] !== $symbol->resolved->implements || (SymbolKind::Interface === $symbol->kind && [] !== $symbol->resolved->extends);
    }

    /**
     * The members of a parent class that its children inherit: all but the private ones.
     *
     * @param array<string, ComposedMember> $members
     * @return array<string, ComposedMember>
     */
    private function inherited(array $members): array
    {
        $inherited = [];
        foreach ($members as $key => $member) {
            if (Visibility::Private !== $member->member->prefix->visibility()) {
                $inherited[$key] = new ComposedMember($member->member, $member->owner, Origin::Inherited);
            }
        }

        return $inherited;
    }

    /** @return array<string, ComposedMember> By kind and name */
    private function declared(Symbol $symbol): array
    {
        $members = [];
        foreach ($symbol->members as $member) {
            $members[$member->kind->value . ':' . $member->name] = new ComposedMember($member, $symbol, Origin::Declared);
        }

        return $members;
    }
}
