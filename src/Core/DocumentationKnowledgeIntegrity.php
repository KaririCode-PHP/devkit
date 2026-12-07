<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use JsonException;

/**
 * Independent consumer admission checks for the versioned interchange profile.
 * Hashes are consistency checks, never authentication.
 *
 * @phpstan-type SymbolIdentity array{name: string, path: string, sha256: string, line: int}
 * @phpstan-type Reference array{from: string, to: string, relation: string, status: string, path: string, line: int}
 * @phpstan-type Inspection array{package: ?string, revision: ?string, tag: ?string, passed: bool, publicationEligible: bool, symbols: list<SymbolIdentity>, references: list<Reference>, issues: list<string>}
 */
final class DocumentationKnowledgeIntegrity
{
    private const array VERSIONS = [
        'inventory' => '1.0',
        'declarations' => '1.11',
        'architecture' => '1.1',
        'traceability' => '1.0',
        'examples' => '1.0',
        'lint' => '1.0',
        'references' => '1.0',
        'provenance' => '1.0',
        'release' => '1.0',
    ];

    /** @return Inspection */
    public function inspect(string $bytes): array
    {
        try {
            $data = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->invalid('Invalid JSON.');
        }
        if (! \is_array($data) || '1.0' !== ($data['schemaVersion'] ?? null) || ! \is_array($data['sections'] ?? null) || ! \is_array($data['manifest'] ?? null)) {
            return $this->invalid('Unsupported knowledge envelope.');
        }

        $sections = $data['sections'];
        $issues = $this->manifestIssues($sections, $data['manifest'], $data['sectionsSha256'] ?? null);
        $inventory = $sections['inventory'] ?? null;
        if (! \is_array($inventory) || ! \is_array($inventory['sources'] ?? null) || ! array_is_list($inventory['sources'])) {
            return $this->invalid('Invalid inventory section.');
        }
        $metadata = $inventory['package'] ?? null;
        if (! \is_array($metadata)) {
            return $this->invalid('Invalid package metadata.');
        }
        $package = $metadata['name'] ?? null;
        if (! \is_string($package) || 1 !== preg_match('~^[a-z0-9][a-z0-9_.-]*/[a-z0-9][a-z0-9_.-]*$~D', $package) || ! \is_string($metadata['php'] ?? null)) {
            return $this->invalid('Invalid package identity.');
        }
        if ($metadata !== ($data['package'] ?? null) || \count($inventory['sources']) !== ($data['sourceCount'] ?? null) || $this->digest($inventory) !== ($data['inventorySha256'] ?? null)) {
            $issues[] = 'Inventory envelope mismatch.';
        }

        $sources = $this->sourceIndex($inventory['sources'], $issues);
        $symbols = $this->symbols($sections['declarations'] ?? null, $sources, $issues);
        $references = $this->references($sections['architecture'] ?? null, $sources, $symbols, $issues);
        $gateIssues = $this->gateIssues($sections, $issues);
        $passed = [] === $gateIssues;
        if ($passed !== ($data['passed'] ?? null) || $gateIssues !== ($data['issues'] ?? null)) {
            $issues[] = 'Gate status mismatch.';
        }

        $revision = $data['revision'] ?? null;
        $requested = $data['provenanceRequested'] ?? null;
        $provenance = $sections['provenance'] ?? null;
        if (true === $requested) {
            if (! \is_array($provenance) || ! \is_string($revision) || 1 !== preg_match('/^[0-9a-f]{40}([0-9a-f]{24})?$/D', $revision) || $revision !== ($provenance['revision'] ?? null) || \count($sources) !== ($provenance['checked'] ?? null)) {
                $issues[] = 'Invalid provenance identity.';
            }
        } elseif (false !== $requested || null !== $revision || \array_key_exists('provenance', $sections)) {
            $issues[] = 'Unexpected provenance state.';
        }

        $tag = null;
        if (\array_key_exists('release', $sections)) {
            $release = $sections['release'];
            if (true !== $requested || ! \is_array($release) || ! \is_string($release['tag'] ?? null) || ! DocumentationReleaseIdentity::validTag($release['tag']) || $revision !== ($release['revision'] ?? null)) {
                $issues[] = 'Invalid release identity.';
            } else {
                $tag = $release['tag'];
            }
        }

        return [
            'package' => $package,
            'revision' => \is_string($revision) ? $revision : null,
            'tag' => $tag,
            'passed' => [] === $issues && $passed,
            'publicationEligible' => [] === $issues && $passed && true === $requested && null !== $tag,
            'symbols' => $symbols,
            'references' => $references,
            'issues' => [...$issues, ...$gateIssues],
        ];
    }

    /** @return Inspection */
    private function invalid(string $issue): array
    {
        return ['package' => null, 'revision' => null, 'tag' => null, 'passed' => false, 'publicationEligible' => false, 'symbols' => [], 'references' => [], 'issues' => [$issue]];
    }

    /**
     * @param array<array-key, mixed> $sections
     * @param array<array-key, mixed> $manifest
     * @return list<string>
     */
    private function manifestIssues(array $sections, array $manifest, mixed $combined): array
    {
        $issues = [];
        $expected = [];
        foreach (self::VERSIONS as $name => $version) {
            if (! \array_key_exists($name, $sections) && \in_array($name, ['provenance', 'release'], true)) {
                continue;
            }
            $section = $sections[$name] ?? null;
            if (! \is_array($section) || $version !== ($section['schemaVersion'] ?? null)) {
                $issues[] = 'Missing or unsupported section: ' . $name;

                continue;
            }
            $expected[] = ['name' => $name, 'schemaVersion' => $version, 'sha256' => $this->digest($section)];
        }
        if (array_keys($sections) !== array_column($expected, 'name') || $manifest !== $expected || $combined !== $this->digest($sections)) {
            $issues[] = 'Section manifest or digest mismatch.';
        }

        return $issues;
    }

    /**
     * @param list<mixed> $entries
     * @param list<string> $issues
     * @return array<string, string>
     */
    private function sourceIndex(array $entries, array &$issues): array
    {
        $sources = [];
        foreach ($entries as $entry) {
            if (! \is_array($entry) || ! \is_string($entry['path'] ?? null) || ! \is_string($entry['sha256'] ?? null) || ! \is_string($entry['role'] ?? null) || ! $this->safePath($entry['path']) || 1 !== preg_match('/^[0-9a-f]{64}$/D', $entry['sha256']) || isset($sources[$entry['path']])) {
                $issues[] = 'Invalid or duplicate source identity.';

                continue;
            }
            $sources[$entry['path']] = $entry['sha256'];
        }

        return $sources;
    }

    /**
     * @param array<string, string> $sources
     * @param list<string> $issues
     * @return list<SymbolIdentity>
     */
    private function symbols(mixed $section, array $sources, array &$issues): array
    {
        if (! \is_array($section) || ! \is_array($section['symbols'] ?? null) || ! array_is_list($section['symbols'])) {
            $issues[] = 'Invalid declaration index.';

            return [];
        }
        $symbols = [];
        foreach ($section['symbols'] as $row) {
            if (! \is_array($row) || ! \is_string($row['name'] ?? null) || '' === $row['name'] || ! \is_string($row['path'] ?? null) || ! \is_string($row['sha256'] ?? null) || ! \is_int($row['line'] ?? null) || $row['line'] < 1 || ($sources[$row['path']] ?? null) !== $row['sha256']) {
                $issues[] = 'Invalid declaration source identity.';

                continue;
            }
            $symbols[] = ['name' => $row['name'], 'path' => $row['path'], 'sha256' => $row['sha256'], 'line' => $row['line']];
        }

        return $symbols;
    }

    /**
     * @param array<string, string> $sources
     * @param list<SymbolIdentity> $symbols
     * @param list<string> $issues
     * @return list<Reference>
     */
    private function references(mixed $section, array $sources, array $symbols, array &$issues): array
    {
        if (! \is_array($section) || ! \is_array($section['edges'] ?? null) || ! array_is_list($section['edges'])) {
            $issues[] = 'Invalid architectural edge index.';

            return [];
        }
        $owners = [];
        foreach ($symbols as $symbol) {
            $owners[strtolower($symbol['name'])][] = $symbol['path'];
        }
        $references = [];
        foreach ($section['edges'] as $row) {
            if (! \is_array($row) || ! \is_string($row['from'] ?? null) || ! \is_string($row['to'] ?? null) || '' === $row['to'] || ! \is_string($row['relation'] ?? null) || ! \is_string($row['status'] ?? null) || ! \is_string($row['path'] ?? null) || ! \is_int($row['line'] ?? null) || $row['line'] < 1 || ! isset($sources[$row['path']]) || ! \in_array($row['path'], $owners[strtolower($row['from'])] ?? [], true) || ! \in_array($row['status'], ['internal', 'outside-inventory', 'ambiguous'], true)) {
                $issues[] = 'Invalid architectural reference.';

                continue;
            }
            $targets = $owners[strtolower($row['to'])] ?? [];
            $expected = match (\count($targets)) {
                0 => 'outside-inventory',
                1 => 'internal',
                default => 'ambiguous',
            };
            if ($expected !== $row['status'] || 1 !== \count($owners[strtolower($row['from'])] ?? [])) {
                $issues[] = 'Architectural reference status or owner mismatch.';

                continue;
            }
            $references[] = ['from' => $row['from'], 'to' => $row['to'], 'relation' => $row['relation'], 'status' => $row['status'], 'path' => $row['path'], 'line' => $row['line']];
        }

        return $references;
    }

    /**
     * @param array<array-key, mixed> $sections
     * @param list<string> $issues
     * @return list<string>
     */
    private function gateIssues(array $sections, array &$issues): array
    {
        $messages = [];
        foreach (['inventory', 'traceability', 'examples', 'lint', 'references', 'provenance', 'release'] as $name) {
            if (! \array_key_exists($name, $sections) && \in_array($name, ['provenance', 'release'], true)) {
                continue;
            }
            $section = $sections[$name] ?? null;
            if (! \is_array($section) || ! \is_array($section['issues'] ?? null) || ! array_is_list($section['issues'])) {
                $issues[] = 'Invalid gate report: ' . $name;

                continue;
            }
            foreach ($section['issues'] as $message) {
                if (! \is_string($message)) {
                    $issues[] = 'Invalid gate diagnostic: ' . $name;

                    continue;
                }
                $messages[] = $name . ': ' . $message;
            }
        }

        return $messages;
    }

    private function safePath(string $path): bool
    {
        if ('' === $path || str_contains($path, '\\') || str_contains($path, ':') || str_contains($path, "\0")) {
            return false;
        }
        foreach (explode('/', $path) as $segment) {
            if (\in_array($segment, ['', '.', '..'], true)) {
                return false;
            }
        }

        return true;
    }

    /** @param array<array-key, mixed> $value */
    private function digest(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
