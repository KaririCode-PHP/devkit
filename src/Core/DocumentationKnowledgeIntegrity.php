<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use JsonException;

/**
 * Independent consumer admission checks for the versioned interchange profile.
 * Hashes are consistency checks, never authentication.
 *
 * @internal
 *
 * @phpstan-type SymbolIdentity array{name: string, path: string, sha256: string, line: int}
 * @phpstan-type Reference array{from: string, to: string, relation: string, status: string, path: string, line: int}
 * @phpstan-type Inspection array{package: ?string, revision: ?string, tag: ?string, passed: bool, publicationEligible: bool, symbols: list<SymbolIdentity>, references: list<Reference>, issues: list<string>}
 * @phpstan-type Identity array{inventory: array<array-key, mixed>, sources: list<mixed>, metadata: array<array-key, mixed>, package: string}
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

    /** Sections whose issues decide the gate status, in the order the export reports them. */
    private const array GATES = ['inventory', 'traceability', 'examples', 'lint', 'references', 'provenance', 'release'];

    /** Sections that only a provenance or release export carries. */
    private const array OPTIONAL = ['provenance', 'release'];

    private const array STATUSES = ['internal', 'outside-inventory', 'ambiguous'];

    /** @return Inspection */
    public function inspect(string $bytes): array
    {
        try {
            $envelope = DocumentationJsonFields::of($this->encodable(json_decode($bytes, true, 512, JSON_THROW_ON_ERROR)));
        } catch (JsonException) {
            return $this->invalid('Invalid JSON.');
        }
        $sections = $envelope?->array('sections');
        $manifest = $envelope?->array('manifest');
        if (! $envelope instanceof DocumentationJsonFields || '1.0' !== $envelope->value('schemaVersion') || null === $sections || null === $manifest) {
            return $this->invalid('Unsupported knowledge envelope.');
        }

        $issues = $this->manifestIssues($sections, $manifest, $envelope->value('sectionsSha256'));
        $identity = $this->identity($sections);
        if (\is_string($identity)) {
            return $this->invalid($identity);
        }

        return $this->assess($envelope, $sections, $identity, $issues);
    }

    /** @return Inspection */
    private function invalid(string $issue): array
    {
        return ['package' => null, 'revision' => null, 'tag' => null, 'passed' => false, 'publicationEligible' => false, 'symbols' => [], 'references' => [], 'issues' => [$issue]];
    }

    /**
     * The package identity the inventory section declares, or why it cannot be read.
     *
     * @param array<array-key, mixed> $sections
     * @return Identity|string
     */
    private function identity(array $sections): array|string
    {
        $inventory = $sections['inventory'] ?? null;
        $sources = DocumentationJsonFields::of($inventory)?->list('sources');
        if (! \is_array($inventory) || null === $sources) {
            return 'Invalid inventory section.';
        }
        $metadata = $inventory['package'] ?? null;
        if (! \is_array($metadata)) {
            return 'Invalid package metadata.';
        }
        $fields = new DocumentationJsonFields($metadata);
        $package = $fields->string('name');
        if (null === $package || 1 !== preg_match('~^[a-z0-9][a-z0-9_.-]*/[a-z0-9][a-z0-9_.-]*$~D', $package) || null === $fields->string('php')) {
            return 'Invalid package identity.';
        }

        return ['inventory' => $inventory, 'sources' => $sources, 'metadata' => $metadata, 'package' => $package];
    }

    /**
     * Check an identified export against its envelope, its sections and its bindings.
     *
     * @param array<array-key, mixed> $sections
     * @param Identity $identity
     * @param list<string> $issues
     * @return Inspection
     */
    private function assess(DocumentationJsonFields $envelope, array $sections, array $identity, array $issues): array
    {
        if ($this->inventoryMismatch($envelope, $identity)) {
            $issues[] = 'Inventory envelope mismatch.';
        }

        $sources = $this->sourceIndex($identity['sources'], $issues);
        $symbols = $this->symbols($sections, $sources, $issues);
        $references = $this->references($sections, $sources, $symbols, $issues);
        $gateIssues = $this->gateIssues($sections, $issues);
        $passed = [] === $gateIssues;
        if ($passed !== $envelope->value('passed') || $gateIssues !== $envelope->value('issues')) {
            $issues[] = 'Gate status mismatch.';
        }

        array_push($issues, ...$this->provenanceIssues($envelope, $sections, \count($sources)));
        $tag = $this->releaseTag($envelope, $sections, $issues);
        $admitted = [] === $issues && $passed;

        return [
            'package' => $identity['package'],
            'revision' => $envelope->string('revision'),
            'tag' => $tag,
            'passed' => $admitted,
            'publicationEligible' => $admitted && true === $envelope->value('provenanceRequested') && null !== $tag,
            'symbols' => $symbols,
            'references' => $references,
            'issues' => [...$issues, ...$gateIssues],
        ];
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
            if ($this->omitted($sections, $name)) {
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
     * Whether an optional section is absent, as it is from an export without provenance or release.
     *
     * @param array<array-key, mixed> $sections
     */
    private function omitted(array $sections, string $name): bool
    {
        return ! \array_key_exists($name, $sections) && \in_array($name, self::OPTIONAL, true);
    }

    /** @param Identity $identity */
    private function inventoryMismatch(DocumentationJsonFields $envelope, array $identity): bool
    {
        return $identity['metadata'] !== $envelope->value('package')
            || \count($identity['sources']) !== $envelope->value('sourceCount')
            || $this->digest($identity['inventory']) !== $envelope->value('inventorySha256');
    }

    /**
     * @param list<mixed> $entries
     * @param list<string> $issues
     * @return array<string, string>
     */
    private function sourceIndex(array $entries, array &$issues): array
    {
        $sources = [];
        foreach (array_map($this->source(...), $entries) as $source) {
            if (null === $source || isset($sources[$source['path']])) {
                $issues[] = 'Invalid or duplicate source identity.';

                continue;
            }
            $sources[$source['path']] = $source['sha256'];
        }

        return $sources;
    }

    /** @return array{path: string, sha256: string}|null */
    private function source(mixed $entry): ?array
    {
        $fields = DocumentationJsonFields::of($entry);
        $path = $fields?->string('path');
        $sha256 = $fields?->string('sha256');
        if (null === $path || null === $sha256 || null === $fields?->string('role') || ! $this->safePath($path) || 1 !== preg_match('/^[0-9a-f]{64}$/D', $sha256)) {
            return null;
        }

        return ['path' => $path, 'sha256' => $sha256];
    }

    /**
     * @param array<array-key, mixed> $sections
     * @param array<string, string> $sources
     * @param list<string> $issues
     * @return list<SymbolIdentity>
     */
    private function symbols(array $sections, array $sources, array &$issues): array
    {
        $rows = DocumentationJsonFields::of($sections['declarations'] ?? null)?->list('symbols');
        if (null === $rows) {
            $issues[] = 'Invalid declaration index.';

            return [];
        }
        $symbols = [];
        foreach (array_map(fn(mixed $row): ?array => $this->symbol($row, $sources), $rows) as $symbol) {
            if (null === $symbol) {
                $issues[] = 'Invalid declaration source identity.';

                continue;
            }
            $symbols[] = $symbol;
        }

        return $symbols;
    }

    /**
     * A declaration whose source identity is in the inventory, or null.
     *
     * @param array<string, string> $sources
     * @return SymbolIdentity|null
     */
    private function symbol(mixed $row, array $sources): ?array
    {
        $fields = DocumentationJsonFields::of($row);
        $name = $fields?->string('name');
        $path = $fields?->string('path');
        $sha256 = $fields?->string('sha256');
        $line = $fields?->int('line');
        if (null === $name || '' === $name || null === $path || null === $sha256 || null === $line || $line < 1 || ($sources[$path] ?? null) !== $sha256) {
            return null;
        }

        return ['name' => $name, 'path' => $path, 'sha256' => $sha256, 'line' => $line];
    }

    /**
     * @param array<array-key, mixed> $sections
     * @param array<string, string> $sources
     * @param list<SymbolIdentity> $symbols
     * @param list<string> $issues
     * @return list<Reference>
     */
    private function references(array $sections, array $sources, array $symbols, array &$issues): array
    {
        $rows = DocumentationJsonFields::of($sections['architecture'] ?? null)?->list('edges');
        if (null === $rows) {
            $issues[] = 'Invalid architectural edge index.';

            return [];
        }
        $owners = $this->owners($symbols);
        $references = [];
        foreach (array_map($this->reference(...), $rows) as $reference) {
            if (null === $reference || ! $this->locates($reference, $sources, $owners)) {
                $issues[] = 'Invalid architectural reference.';

                continue;
            }
            if (! $this->classifies($reference, $owners)) {
                $issues[] = 'Architectural reference status or owner mismatch.';

                continue;
            }
            $references[] = $reference;
        }

        return $references;
    }

    /**
     * The files that declare each name, keyed by the lowercase name.
     *
     * @param list<SymbolIdentity> $symbols
     * @return array<string, list<string>>
     */
    private function owners(array $symbols): array
    {
        $owners = [];
        foreach ($symbols as $symbol) {
            $owners[strtolower($symbol['name'])][] = $symbol['path'];
        }

        return $owners;
    }

    /** @return Reference|null */
    private function reference(mixed $row): ?array
    {
        $fields = DocumentationJsonFields::of($row);
        $from = $fields?->string('from');
        $to = $fields?->string('to');
        $relation = $fields?->string('relation');
        $status = $fields?->string('status');
        $path = $fields?->string('path');
        $line = $fields?->int('line');
        if (null === $from || null === $to || '' === $to || null === $relation || null === $status || null === $path || null === $line || $line < 1) {
            return null;
        }

        return ['from' => $from, 'to' => $to, 'relation' => $relation, 'status' => $status, 'path' => $path, 'line' => $line];
    }

    /**
     * Whether the reference has a known status and sits in an inventoried file that declares its origin.
     *
     * @param Reference $reference
     * @param array<string, string> $sources
     * @param array<string, list<string>> $owners
     */
    private function locates(array $reference, array $sources, array $owners): bool
    {
        return isset($sources[$reference['path']])
            && \in_array($reference['path'], $owners[strtolower($reference['from'])] ?? [], true)
            && \in_array($reference['status'], self::STATUSES, true);
    }

    /**
     * Whether the recorded status is the one the declarations give and the origin is declared once.
     *
     * @param Reference $reference
     * @param array<string, list<string>> $owners
     */
    private function classifies(array $reference, array $owners): bool
    {
        $expected = match (\count($owners[strtolower($reference['to'])] ?? [])) {
            0 => 'outside-inventory',
            1 => 'internal',
            default => 'ambiguous',
        };

        return $expected === $reference['status'] && 1 === \count($owners[strtolower($reference['from'])]);
    }

    /**
     * @param array<array-key, mixed> $sections
     * @param list<string> $issues
     * @return list<string>
     */
    private function gateIssues(array $sections, array &$issues): array
    {
        $messages = [];
        foreach (self::GATES as $name) {
            if ($this->omitted($sections, $name)) {
                continue;
            }
            $diagnostics = DocumentationJsonFields::of($sections[$name] ?? null)?->list('issues');
            if (null === $diagnostics) {
                $issues[] = 'Invalid gate report: ' . $name;

                continue;
            }
            $strings = Decoded::strings($diagnostics);
            if (\count($strings) !== \count($diagnostics)) {
                array_push($issues, ...array_fill(0, \count($diagnostics) - \count($strings), 'Invalid gate diagnostic: ' . $name));
            }
            foreach ($strings as $message) {
                $messages[] = $name . ': ' . $message;
            }
        }

        return $messages;
    }

    /**
     * @param array<array-key, mixed> $sections
     * @return list<string>
     */
    private function provenanceIssues(DocumentationJsonFields $envelope, array $sections, int $checked): array
    {
        $requested = $envelope->value('provenanceRequested');
        if (true === $requested) {
            return $this->provenanceHolds($sections['provenance'] ?? null, $envelope->value('revision'), $checked) ? [] : ['Invalid provenance identity.'];
        }
        if (false !== $requested || null !== $envelope->value('revision') || \array_key_exists('provenance', $sections)) {
            return ['Unexpected provenance state.'];
        }

        return [];
    }

    /** Whether the provenance section names the export revision and checked every inventoried source. */
    private function provenanceHolds(mixed $section, mixed $revision, int $checked): bool
    {
        $provenance = DocumentationJsonFields::of($section);

        return $provenance instanceof DocumentationJsonFields
            && \is_string($revision)
            && 1 === preg_match('/^[0-9a-f]{40}([0-9a-f]{24})?$/D', $revision)
            && $revision === $provenance->value('revision')
            && $checked === $provenance->value('checked');
    }

    /**
     * The release tag the export is bound to; null when it has no valid release section.
     *
     * @param array<array-key, mixed> $sections
     * @param list<string> $issues
     */
    private function releaseTag(DocumentationJsonFields $envelope, array $sections, array &$issues): ?string
    {
        if (! \array_key_exists('release', $sections)) {
            return null;
        }
        $release = DocumentationJsonFields::of($sections['release']);
        $tag = $release?->string('tag');
        if (true !== $envelope->value('provenanceRequested') || ! $release instanceof DocumentationJsonFields || null === $tag || ! DocumentationReleaseIdentity::validTag($tag) || $envelope->value('revision') !== $release->value('revision')) {
            $issues[] = 'Invalid release identity.';

            return null;
        }

        return $tag;
    }

    private function safePath(string $path): bool
    {
        if ('' === $path || str_contains($path, '\\') || str_contains($path, ':') || str_contains($path, "\0")) {
            return false;
        }

        return array_all(explode('/', $path), fn($segment): bool => ! \in_array($segment, ['', '.', '..'], true));
    }

    /** @param array<array-key, mixed> $value */
    private function digest(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** The decoded value, once it is known to encode again: a number beyond the float range decodes to INF, which the digests of the export cannot encode. */
    private function encodable(mixed $data): mixed
    {
        json_encode($data, JSON_THROW_ON_ERROR);

        return $data;
    }
}
