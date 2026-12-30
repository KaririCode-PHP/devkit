<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\ComposedMethod;
use KaririCode\Devkit\Documentation\CompositionIssue;
use KaririCode\Devkit\Documentation\CompositionProblem;
use KaririCode\Devkit\Documentation\HierarchyRelation;
use KaririCode\Devkit\Documentation\MethodComposition;
use KaririCode\Devkit\Documentation\Origin;
use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\SymbolIndex;
use KaririCode\Devkit\Documentation\Visibility;

/**
 * Works out which methods each PHP type of a project has: its own, those of its traits and those it inherits. When a
 * declaration is missing or a rule of PHP leaves one of them in doubt, the inherited and composed ones are left out,
 * with the reasons.
 *
 * @internal
 */
final class DocumentationMethodComposition
{
    /**
     * @param list<Symbol> $symbols
     * @return list<MethodComposition>
     */
    public function build(array $symbols): array
    {
        $scope = new DocumentationCompositionScope(new SymbolIndex($symbols));

        return array_map(fn(Symbol $symbol): MethodComposition => $this->compose($symbol, $scope), $symbols);
    }

    private function compose(Symbol $symbol, DocumentationCompositionScope $scope): MethodComposition
    {
        $name = $symbol->name;
        $key = strtolower($name);
        if (1 !== \count($scope->index->named($name))) {
            return new MethodComposition($name, [], [new CompositionIssue($name, $name, CompositionProblem::Ambiguous)]);
        }
        if (isset($scope->active[$key])) {
            return new MethodComposition($name, [], [new CompositionIssue($name, $name, CompositionProblem::Cycle)]);
        }

        $scope = $scope->enter($key);
        $issues = [];
        $own = $this->declared($symbol);
        $inherited = $this->parents($symbol, $scope, $issues);
        $traits = $this->traits($symbol, $scope, $own, $issues);
        array_push($issues, ...$this->abstractTraitIssues($name, $traits, $inherited, $own));
        foreach (array_replace($traits, $own) as $method => $composed) {
            if (isset($inherited[$method])) {
                array_push($issues, ...$this->overrideIssues($name, $method, $composed, $inherited[$method]));
            }
        }

        // Do not advertise inherited or composed methods if any dependency
        // or composition rule in this scope is uncertain.
        return new MethodComposition($name, [] === $issues ? array_replace($inherited, $traits, $own) : $own, $issues);
    }

    /**
     * Report each abstract trait method that a parent also provides and the class does not declare.
     *
     * @param array<string, ComposedMethod> $traits
     * @param array<string, ComposedMethod> $inherited
     * @param array<string, ComposedMethod> $own
     * @return list<CompositionIssue>
     */
    private function abstractTraitIssues(string $owner, array $traits, array $inherited, array $own): array
    {
        $issues = [];
        foreach ($traits as $key => $method) {
            if ($method->isAbstract() && isset($inherited[$key]) && ! isset($own[$key])) {
                $issues[] = new CompositionIssue($owner, $method->name, CompositionProblem::AbstractTraitParentInteraction);
            }
        }

        return $issues;
    }

    /**
     * Check a method against the parent method it overrides. Overriding a final method is always an
     * issue; a constructor is otherwise compared only with an abstract parent constructor.
     *
     * @return list<CompositionIssue>
     */
    private function overrideIssues(string $owner, string $key, ComposedMethod $method, ComposedMethod $parent): array
    {
        $issues = [];
        if ($parent->final) {
            $issues[] = new CompositionIssue($owner, $method->name, CompositionProblem::FinalParentOverride);
        }
        if ('__construct' === $key && ! $parent->isAbstract()) {
            return $issues;
        }
        if ($method->visibility->isNarrowerThan($parent->visibility)) {
            $issues[] = new CompositionIssue($owner, $method->name, CompositionProblem::ReducedParentVisibility);
        }
        if ($parent->isStatic() !== $method->isStatic()) {
            $issues[] = new CompositionIssue($owner, $method->name, CompositionProblem::ChangedParentStatic);
        }

        return $issues;
    }

    /** @return array<string, ComposedMethod> */
    private function declared(Symbol $symbol): array
    {
        $methods = [];
        foreach ($symbol->methods as $method) {
            $methods[strtolower($method->name)] = ComposedMethod::declared($method, $symbol);
        }

        return $methods;
    }

    /**
     * @param list<CompositionIssue> $issues
     * @return array<string, ComposedMethod>
     */
    private function parents(Symbol $symbol, DocumentationCompositionScope $scope, array &$issues): array
    {
        $methods = [];
        foreach ($symbol->resolved->extends as $target) {
            $parent = $this->dependency($symbol, HierarchyRelation::Extends, $target, $scope);
            array_push($issues, ...$parent->issues);
            foreach ($parent->methods as $key => $method) {
                if (Visibility::Private === $method->visibility) {
                    continue;
                }
                $inherited = $method->from(Origin::Inherited);
                if (isset($methods[$key]) && ! $methods[$key]->equals($inherited)) {
                    $issues[] = new CompositionIssue($symbol->name, $method->name, CompositionProblem::MultipleInterfaceDeclarations);

                    continue;
                }
                $methods[$key] = $inherited;
            }
        }

        return $methods;
    }

    /**
     * @param array<string, ComposedMethod> $own
     * @param list<CompositionIssue> $issues
     * @return array<string, ComposedMethod>
     */
    private function traits(Symbol $symbol, DocumentationCompositionScope $scope, array $own, array &$issues): array
    {
        $methods = [];
        $resolver = new DocumentationTraitAdaptations($symbol->context);
        foreach ($symbol->resolved->traitUses as $use) {
            $candidates = [];
            foreach ($use->names as $target) {
                $trait = $this->dependency($symbol, HierarchyRelation::Uses, $target, $scope);
                array_push($issues, ...$trait->issues);
                $candidates[strtolower($target)] = $trait->methods;
            }
            $selection = $resolver->select($candidates, $use->adaptations, $own);
            if ($selection instanceof CompositionProblem) {
                $issues[] = new CompositionIssue($symbol->name, implode(', ', $use->names), $selection);

                continue;
            }

            foreach ($selection as $key => $method) {
                if (isset($methods[$key]) && ! $methods[$key]->equals($method)) {
                    $issues[] = new CompositionIssue($symbol->name, $method->name, CompositionProblem::TraitMethodCollision);

                    continue;
                }
                $methods[$key] = $method;
            }
        }

        return $methods;
    }

    private function dependency(Symbol $symbol, HierarchyRelation $relation, string $target, DocumentationCompositionScope $scope): MethodComposition
    {
        $dependency = $scope->index->find($target, $relation->target($symbol->kind));

        return $dependency instanceof Symbol
            ? $this->compose($dependency, $scope)
            : new MethodComposition($target, [], [new CompositionIssue($symbol->name, $target, $dependency)]);
    }
}
