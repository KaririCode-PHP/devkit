<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use Generator;
use KaririCode\Devkit\Documentation\Architecture;
use KaririCode\Devkit\Documentation\Dependency;
use KaririCode\Devkit\Documentation\DependencyRelation;
use KaririCode\Devkit\Documentation\DependencyStatus;
use KaririCode\Devkit\Documentation\MemberKind;
use KaririCode\Devkit\Documentation\ReferenceGraph;
use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\SymbolCoupling;
use KaririCode\Devkit\Documentation\SymbolIndex;
use KaririCode\Devkit\Documentation\TypeAtomKind;
use KaririCode\Devkit\Documentation\TypeResolution;

/**
 * Builds the dependency graph of the PHP declarations of a project: what each of them extends, implements, uses or
 * names as a type. It reads declarations only, so what the body of a method creates or calls is not in the graph.
 *
 * @internal
 */
final class DocumentationArchitecture
{
    /** @param list<Symbol> $symbols */
    public function build(array $symbols): Architecture
    {
        $index = new SymbolIndex($symbols);
        $declared = [];
        $ambiguous = [];
        foreach ($index->byName() as $group) {
            if (1 === \count($group)) {
                $declared[] = $group[0];
            } else {
                $ambiguous[] = $group[0]->name;
            }
        }

        $edges = [];
        foreach ($declared as $symbol) {
            foreach ($this->targets($symbol) as $site => $target) {
                $edges[] = $this->dependency($symbol, $target, $site, $index);
            }
        }
        $internal = $this->graph($edges, DependencyStatus::Internal);

        return new Architecture(
            nodes: $this->nodes($declared, $edges, $internal),
            edges: $edges,
            cycles: new DocumentationDependencyCycles()->find(array_map(static fn(Symbol $symbol): string => $symbol->name, $declared), $internal),
            ambiguous: $ambiguous,
            namespaces: new DocumentationNamespaceGraph()->build($declared, $edges),
        );
    }

    /**
     * The coupling of each declaration whose name is unique.
     *
     * @param list<Symbol> $declared
     * @param list<Dependency> $edges
     * @return list<SymbolCoupling>
     */
    private function nodes(array $declared, array $edges, ReferenceGraph $internal): array
    {
        $external = $this->graph($edges, DependencyStatus::OutsideInventory);
        $uncertain = $this->graph($edges, DependencyStatus::Ambiguous);

        return array_map(static function (Symbol $symbol) use ($internal, $external, $uncertain): SymbolCoupling {
            $key = strtolower($symbol->name);

            return new SymbolCoupling($symbol, $internal->incoming($key), $internal->outgoing($key), $external->outgoing($key), $uncertain->outgoing($key));
        }, $declared);
    }

    /**
     * The dependencies of one status, by lower-case names.
     *
     * @param list<Dependency> $edges
     */
    private function graph(array $edges, DependencyStatus $status): ReferenceGraph
    {
        $targets = [];
        foreach ($edges as $edge) {
            if ($status !== $edge->status) {
                continue;
            }
            $from = strtolower($edge->from);
            $to = strtolower($edge->to);
            $targets[$from][$to] = ($targets[$from][$to] ?? 0) + 1;
        }

        return new ReferenceGraph($targets);
    }

    /** @return Generator<DocumentationDependencySite, string> The name that each place of the declaration depends on */
    private function targets(Symbol $symbol): Generator
    {
        foreach ($symbol->resolved->extends as $name) {
            yield new DocumentationDependencySite(DependencyRelation::Extends, $symbol->line) => $name;
        }
        foreach ($symbol->resolved->implements as $name) {
            yield new DocumentationDependencySite(DependencyRelation::Implements, $symbol->line) => $name;
        }
        foreach ($symbol->resolved->traitUses as $use) {
            foreach ($use->names as $name) {
                yield new DocumentationDependencySite(DependencyRelation::TraitUse, $use->line) => $name;
            }
        }
        yield from $this->methodTargets($symbol);
        yield from $this->memberTargets($symbol);
    }

    /** @return Generator<DocumentationDependencySite, string> Types declared by methods and their parameters */
    private function methodTargets(Symbol $symbol): Generator
    {
        foreach ($symbol->methods as $position => $method) {
            $types = $symbol->types->methods[$position];
            yield from $this->typeTargets($symbol, $types->return, new DocumentationDependencySite(DependencyRelation::ReturnType, $method->line, $method->name));
            foreach ($method->parameters as $index => $parameter) {
                yield from $this->typeTargets($symbol, $types->parameters[$index], new DocumentationDependencySite(DependencyRelation::ParameterType, $parameter->line, $method->name . ':$' . $parameter->name));
            }
        }
    }

    /** @return Generator<DocumentationDependencySite, string> Types declared by properties and constants */
    private function memberTargets(Symbol $symbol): Generator
    {
        foreach ($symbol->members as $position => $member) {
            // An enum case declares no type, so it depends on nothing.
            $relation = MemberKind::Constant === $member->kind ? DependencyRelation::ConstantType : DependencyRelation::PropertyType;
            yield from $this->typeTargets($symbol, $symbol->types->members[$position], new DocumentationDependencySite($relation, $member->line, $member->name));
        }
    }

    /** @return Generator<DocumentationDependencySite, string> The other declarations that a type names */
    private function typeTargets(Symbol $symbol, ?TypeResolution $type, DocumentationDependencySite $site): Generator
    {
        foreach ($type->atoms ?? [] as $atom) {
            if (TypeAtomKind::Builtin !== $atom->kind && null !== $atom->target && 0 !== strcasecmp($symbol->name, $atom->target)) {
                yield $site => $atom->target;
            }
        }
    }

    /** A dependency on a name that the inventory declares once goes to that name as it is declared. */
    private function dependency(Symbol $symbol, string $target, DocumentationDependencySite $site, SymbolIndex $index): Dependency
    {
        $matches = $index->named($target);
        $status = DependencyStatus::ofDeclarations(\count($matches));

        return new Dependency(
            from: $symbol->name,
            to: DependencyStatus::Internal === $status ? $matches[0]->name : $target,
            relation: $site->relation,
            path: $symbol->source->path,
            line: $site->line,
            member: $site->member,
            status: $status,
        );
    }
}
