<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\AdmittedExport;
use KaririCode\Devkit\Documentation\ComponentCoupling;
use KaririCode\Devkit\Documentation\ComponentDependency;
use KaririCode\Devkit\Documentation\ComponentDependencyStatus;
use KaririCode\Devkit\Documentation\ComponentGraph;
use KaririCode\Devkit\Documentation\ComponentSymbol;
use KaririCode\Devkit\Documentation\DependencyStatus;
use KaririCode\Devkit\Documentation\Federation;
use KaririCode\Devkit\Documentation\ReferenceCount;
use KaririCode\Devkit\Documentation\ReferenceGraph;

/**
 * Joins the knowledge exports of several components, and finds which component declares what another one refers to. The
 * owner of a name is the component whose export declares it, never the one whose prefix the name starts with.
 *
 * @internal
 */
final class DocumentationKnowledgeFederation
{
    /** @param list<string> $artifacts */
    public function build(array $artifacts, bool $publication = false): Federation
    {
        $issues = [];
        $exports = new DocumentationKnowledgeIntegrity()->admit($artifacts, $publication, $issues);
        $owners = $this->owners($exports);
        $dependencies = $this->dependencies($exports, $owners);
        ksort($exports, SORT_STRING);

        return new Federation($publication, array_values($exports), array_merge(...array_values($owners)), $dependencies, $this->graph($exports, $dependencies), $issues);
    }

    /**
     * The admitted symbols by lowercase name, names in byte order, the owners of one
     * name in the order they were admitted.
     *
     * @param array<string, AdmittedExport> $exports
     * @return array<string, non-empty-list<ComponentSymbol>>
     */
    private function owners(array $exports): array
    {
        $owners = [];
        foreach ($exports as $export) {
            foreach ($export->symbols as $symbol) {
                $owners[strtolower($symbol->name)][] = new ComponentSymbol($export->package, $symbol);
            }
        }
        ksort($owners, SORT_STRING);

        return $owners;
    }

    /**
     * Resolve each reference that leaves its own inventory against the admitted owners.
     *
     * @param array<string, AdmittedExport> $exports
     * @param array<string, non-empty-list<ComponentSymbol>> $owners
     * @return list<ComponentDependency>
     */
    private function dependencies(array $exports, array $owners): array
    {
        $dependencies = [];
        foreach ($exports as $export) {
            foreach ($export->references as $reference) {
                if (DependencyStatus::OutsideInventory === $reference->status) {
                    $dependencies[] = new ComponentDependency($export->package, $reference, $owners[strtolower($reference->to)] ?? []);
                }
            }
        }

        return $dependencies;
    }

    /**
     * The nodes, edges and cycles between the given components.
     *
     * @param array<string, AdmittedExport> $exports By package, in the order of the nodes
     * @param list<ComponentDependency> $dependencies
     */
    private function graph(array $exports, array $dependencies): ComponentGraph
    {
        $counts = $this->counts($dependencies);
        $graph = new ReferenceGraph($counts);
        $nodes = [];
        $edges = [];
        foreach ($exports as $package => $export) {
            $nodes[] = new ComponentCoupling($export->package, $graph->incoming($package), $graph->outgoing($package));
            $targets = $counts[$package] ?? [];
            ksort($targets, SORT_STRING);
            foreach ($targets as $target => $count) {
                $edges[] = new ReferenceCount($package, $target, $count);
            }
        }

        return new ComponentGraph($nodes, $edges, new DocumentationDependencyCycles()->find(array_keys($exports), $graph));
    }

    /**
     * How many references lead from one component to another, by both packages.
     *
     * @param list<ComponentDependency> $dependencies
     * @return array<string, array<string, int>>
     */
    private function counts(array $dependencies): array
    {
        $counts = [];
        foreach ($dependencies as $dependency) {
            if (ComponentDependencyStatus::CrossComponent !== $dependency->status || ! $dependency->target instanceof ComponentSymbol) {
                continue;
            }
            $from = $dependency->package->name;
            $to = $dependency->target->package->name;
            $counts[$from][$to] = ($counts[$from][$to] ?? 0) + 1;
        }

        return $counts;
    }
}
