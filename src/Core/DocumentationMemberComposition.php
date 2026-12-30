<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Bounded selection of explicitly declared properties and constants.
 *
 * @internal
 *
 * @phpstan-import-type Member from DocumentationMembers
 * @phpstan-import-type Resolved from DocumentationNamespaceResolver
 * @phpstan-type Node array{name: string, kind: string, path: string, sha256: string, members: list<Member>, resolvedRelationships: Resolved}
 * @phpstan-type Entry array{kind: string, name: string, owner: string, path: string, sha256: string, line: int, visibility: string, origin: string}
 * @phpstan-type Report array{name: string, members: list<Entry>, issues: list<string>, complete: bool}
 */
final class DocumentationMemberComposition
{
    /**
     * @param list<Node> $nodes
     * @return list<Report>
     */
    public function build(array $nodes): array
    {
        $index = [];
        foreach ($nodes as $node) {
            $index[strtolower($node['name'])][] = $node;
        }

        $reports = [];
        foreach ($nodes as $node) {
            $own = $this->declared($node);
            $issues = [];
            $selected = $this->select($node, $index, [], $issues);
            $reports[] = [
                'name' => $node['name'],
                'members' => array_values([] === $issues ? $selected : $own),
                'issues' => $issues,
                'complete' => [] === $issues,
            ];
        }

        return $reports;
    }

    /**
     * @param Node $node
     * @param array<string, list<Node>> $index
     * @param array<string, true> $active
     * @param list<string> $issues
     * @return array<string, Entry>
     */
    private function select(array $node, array $index, array $active, array &$issues): array
    {
        $key = strtolower($node['name']);
        $own = $this->declared($node);
        if (isset($active[$key]) || 1 !== \count($index[$key] ?? [])) {
            $issues[] = 'cycle-or-ambiguous: ' . $node['name'];

            return [];
        }

        $active[$key] = true;
        if ($this->hasTraitOrInterfaceMembers($node)) {
            $issues[] = 'trait-or-interface-members-unresolved: ' . $node['name'];

            return $own;
        }

        $selected = [];
        foreach ($node['resolvedRelationships']['extends'] as $target) {
            $matches = $index[strtolower($target)] ?? [];
            if (1 !== \count($matches) || 'class' !== $matches[0]['kind']) {
                $issues[] = 'parent-unresolved: ' . $target;

                continue;
            }
            $selected = array_replace($selected, $this->inherited($this->select($matches[0], $index, $active, $issues)));
        }

        return array_replace($selected, $own);
    }

    /**
     * Whether the node may take members from a trait or an interface, which this selection does not
     * resolve: it uses a trait, implements an interface or is an interface that extends another.
     *
     * @param Node $node
     */
    private function hasTraitOrInterfaceMembers(array $node): bool
    {
        $relationships = $node['resolvedRelationships'];

        return [] !== $relationships['traitUses'] || [] !== $relationships['implements'] || ('interface' === $node['kind'] && [] !== $relationships['extends']);
    }

    /**
     * The members of a parent class that its children inherit: all but the private ones.
     *
     * @param array<string, Entry> $members
     * @return array<string, Entry>
     */
    private function inherited(array $members): array
    {
        $inherited = [];
        foreach ($members as $memberKey => $entry) {
            if ('private' === $entry['visibility']) {
                continue;
            }
            $entry['origin'] = 'inherited';
            $inherited[$memberKey] = $entry;
        }

        return $inherited;
    }

    /**
     * @param Node $node
     * @return array<string, Entry>
     */
    private function declared(array $node): array
    {
        $members = [];
        foreach ($node['members'] as $member) {
            $visibility = match (true) {
                \in_array('private', $member['modifiers'], true) => 'private',
                \in_array('protected', $member['modifiers'], true) => 'protected',
                default => 'public',
            };
            $members[$member['kind'] . ':' . $member['name']] = [
                'kind' => $member['kind'],
                'name' => $member['name'],
                'owner' => $node['name'],
                'path' => $node['path'],
                'sha256' => $node['sha256'],
                'line' => $member['line'],
                'visibility' => $visibility,
                'origin' => 'declared',
            ];
        }

        return $members;
    }
}
