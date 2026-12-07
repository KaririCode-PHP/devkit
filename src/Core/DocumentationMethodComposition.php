<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Conservative method composition over inventoried declarations.
 *
 * @phpstan-import-type Method from DocumentationDeclarationDetails
 * @phpstan-import-type Relationships from DocumentationRelationships
 * @phpstan-import-type Resolved from DocumentationNamespaceResolver
 * @phpstan-import-type Context from DocumentationNamespaceResolver
 * @phpstan-type Node array{name: string, kind: string, path: string, sha256: string, methods: list<Method>, relationships: Relationships, resolvedRelationships: Resolved, namespaceContext: Context}
 * @phpstan-type Entry array{name: string, declaredName: string, owner: string, path: string, sha256: string, line: int, visibility: string, abstract: bool, final: bool, static: bool, origin: string}
 * @phpstan-type Diagnostic array{owner: string, target: string, reason: string}
 * @phpstan-type Result array{methods: array<string, Entry>, issues: list<Diagnostic>}
 * @phpstan-type Composition array{name: string, methods: list<Entry>, issues: list<Diagnostic>, complete: bool}
 */
final class DocumentationMethodComposition
{
    /**
     * @param list<Node> $nodes
     * @return list<Composition>
     */
    public function build(array $nodes): array
    {
        $index = [];
        foreach ($nodes as $node) {
            $index[strtolower($node['name'])][] = $node;
        }

        $reports = [];
        foreach ($nodes as $node) {
            $result = $this->compose($node, $index, []);
            $reports[] = [
                'name' => $node['name'],
                'methods' => array_values($result['methods']),
                'issues' => $result['issues'],
                'complete' => [] === $result['issues'],
            ];
        }

        return $reports;
    }

    /**
     * @param Node $node
     * @param array<string, list<Node>> $index
     * @param array<string, true> $active
     * @return Result
     */
    private function compose(array $node, array $index, array $active): array
    {
        $name = $node['name'];
        $key = strtolower($name);
        $own = $this->declared($node);
        if (1 !== \count($index[$key] ?? [])) {
            return ['methods' => [], 'issues' => [$this->issue($name, $name, 'ambiguous')]];
        }
        if (isset($active[$key])) {
            return ['methods' => [], 'issues' => [$this->issue($name, $name, 'cycle')]];
        }

        $active[$key] = true;
        $issues = [];
        $inherited = $this->parents($node, $index, $active, $issues);
        $traits = $this->traits($node, $index, $active, $own, $issues);
        foreach ($traits as $method => $entry) {
            if ($entry['abstract'] && isset($inherited[$method]) && ! isset($own[$method])) {
                $issues[] = $this->issue($name, $entry['name'], 'abstract-trait-parent-interaction');
            }
        }

        foreach (array_replace($traits, $own) as $method => $entry) {
            if (! isset($inherited[$method])) {
                continue;
            }
            $parent = $inherited[$method];
            if ($parent['final']) {
                $issues[] = $this->issue($name, $entry['name'], 'final-parent-override');
            }
            if ('__construct' === $method && ! $parent['abstract']) {
                continue;
            }
            if ('public' === $parent['visibility'] && 'public' !== $entry['visibility'] || 'protected' === $parent['visibility'] && 'private' === $entry['visibility']) {
                $issues[] = $this->issue($name, $entry['name'], 'reduced-parent-visibility');
            }
            if ($parent['static'] !== $entry['static']) {
                $issues[] = $this->issue($name, $entry['name'], 'changed-parent-static');
            }
        }

        // Do not advertise inherited or composed methods if any dependency
        // or composition rule in this scope is uncertain.
        return [
            'methods' => [] === $issues ? array_replace($inherited, $traits, $own) : $own,
            'issues' => $issues,
        ];
    }

    /**
     * @param Node $node
     * @return array<string, Entry>
     */
    private function declared(array $node): array
    {
        $methods = [];
        foreach ($node['methods'] as $method) {
            $methods[strtolower($method['name'])] = [
                'name' => $method['name'],
                'declaredName' => $method['name'],
                'owner' => $node['name'],
                'path' => $node['path'],
                'sha256' => $node['sha256'],
                'line' => $method['line'],
                'visibility' => $method['visibility'],
                'abstract' => 'interface' === $node['kind'] || \in_array('abstract', $method['modifiers'], true),
                'final' => \in_array('final', $method['modifiers'], true),
                'static' => \in_array('static', $method['modifiers'], true),
                'origin' => 'declared',
            ];
        }

        return $methods;
    }

    /**
     * @param Node $node
     * @param array<string, list<Node>> $index
     * @param array<string, true> $active
     * @param list<Diagnostic> $issues
     * @return array<string, Entry>
     */
    private function parents(array $node, array $index, array $active, array &$issues): array
    {
        $methods = [];
        $expected = 'interface' === $node['kind'] ? 'interface' : 'class';
        foreach ($node['resolvedRelationships']['extends'] as $target) {
            $result = $this->dependency($node['name'], $target, $expected, $index, $active);
            array_push($issues, ...$result['issues']);
            foreach ($result['methods'] as $key => $entry) {
                if ('private' === $entry['visibility']) {
                    continue;
                }
                $entry['origin'] = 'inherited';
                if (isset($methods[$key]) && $methods[$key] !== $entry) {
                    $issues[] = $this->issue($node['name'], $entry['name'], 'multiple-interface-declarations');

                    continue;
                }
                $methods[$key] = $entry;
            }
        }

        return $methods;
    }

    /**
     * @param Node $node
     * @param array<string, list<Node>> $index
     * @param array<string, true> $active
     * @param array<string, Entry> $own
     * @param list<Diagnostic> $issues
     * @return array<string, Entry>
     */
    private function traits(array $node, array $index, array $active, array $own, array &$issues): array
    {
        $methods = [];
        $resolver = new DocumentationTraitAdaptations($node['namespaceContext']);
        foreach ($node['resolvedRelationships']['traitUses'] as $position => $group) {
            $candidates = [];
            foreach ($group as $target) {
                $result = $this->dependency($node['name'], $target, 'trait', $index, $active);
                array_push($issues, ...$result['issues']);
                $candidates[strtolower($target)] = $result['methods'];
            }
            $adaptations = $node['relationships']['traitUses'][$position]['adaptations'] ?? null;
            $selection = $resolver->select($candidates, $adaptations, $own);
            if (null !== $selection['reason']) {
                $issues[] = $this->issue($node['name'], implode(', ', $group), $selection['reason']);

                continue;
            }

            foreach ($selection['methods'] as $key => $entry) {
                if (isset($methods[$key]) && $methods[$key] !== $entry) {
                    $issues[] = $this->issue($node['name'], $entry['name'], 'trait-method-collision');

                    continue;
                }
                $methods[$key] = $entry;
            }
        }

        return $methods;
    }

    /**
     * @param array<string, list<Node>> $index
     * @param array<string, true> $active
     * @return Result
     */
    private function dependency(string $owner, string $target, string $expected, array $index, array $active): array
    {
        $matches = $index[strtolower($target)] ?? [];
        $reason = match (true) {
            [] === $matches => 'outside-inventory',
            1 !== \count($matches) => 'ambiguous',
            $matches[0]['kind'] !== $expected => 'kind-mismatch',
            default => null,
        };
        if (null !== $reason) {
            return ['methods' => [], 'issues' => [$this->issue($owner, $target, $reason)]];
        }

        return $this->compose($matches[0], $index, $active);
    }

    /** @return Diagnostic */
    private function issue(string $owner, string $target, string $reason): array
    {
        return ['owner' => $owner, 'target' => $target, 'reason' => $reason];
    }
}
