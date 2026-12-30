<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Documentation\SymbolKind;
use KaririCode\Devkit\Exception\InvalidDocumentationTraceabilityManifestException;
use KaririCode\Devkit\Exception\UnreadableDocumentationTraceabilityException;

/**
 * Verify explicit documentation links against inventoried source identities.
 *
 * @internal
 *
 * @phpstan-type Endpoint array{kind: string, id: string, path: string, line: ?int, sha256: string, role: string}
 * @phpstan-type Link array{relation: string, from: Endpoint, to: Endpoint}
 */
final readonly class DocumentationTraceability
{
    private const string MANIFEST = 'docs/traceability.json';

    private const array RELATIONS = ['implements', 'specifies', 'decides', 'verifies', 'documents', 'supports'];

    public function __construct(
        private DocumentationInventory $inventory = new DocumentationInventory(),
        private DocumentationSymbols $symbols = new DocumentationSymbols(),
    ) {}

    /** @return array{schemaVersion: string, configured: bool, manifestSha256: ?string, sources: list<Endpoint>, contracts: list<Endpoint>, links: list<Link>, issues: list<string>} */
    public function build(string $root, bool $required = false): array
    {
        $files = $this->files($root);
        $declarations = $this->declarations($root);
        $manifest = $files['byPath'][self::MANIFEST] ?? null;
        $result = match (true) {
            null !== $manifest => $this->links($root, $manifest['sha256'], $files['byPath'], $declarations['byName']),
            $required => ['links' => [], 'issues' => ['Missing required traceability manifest: ' . self::MANIFEST]],
            default => ['links' => [], 'issues' => []],
        };

        return [
            'schemaVersion' => '1.0',
            'configured' => null !== $manifest,
            'manifestSha256' => $manifest['sha256'] ?? null,
            'sources' => $files['sources'],
            'contracts' => $declarations['contracts'],
            'links' => $result['links'],
            'issues' => $result['issues'],
        ];
    }

    /**
     * The inventoried files by path, and the specifications, decisions, evidence and tests
     * among them.
     *
     * @return array{byPath: array<string, Endpoint>, sources: list<Endpoint>}
     */
    private function files(string $root): array
    {
        $files = [];
        $sources = [];
        foreach ($this->inventory->discover($root)->sources as $source) {
            $endpoint = [
                'kind' => 'file',
                'id' => $source->path,
                'path' => $source->path,
                'line' => null,
                'sha256' => $source->sha256,
                'role' => $source->role->value,
            ];
            $files[$source->path] = $endpoint;
            if (\in_array($source->role, [SourceRole::Specification, SourceRole::Decision, SourceRole::Evidence, SourceRole::Test], true)) {
                $sources[] = $endpoint;
            }
        }

        return ['byPath' => $files, 'sources' => $sources];
    }

    /**
     * The declared symbols by lowercase name, and the interfaces among them.
     *
     * @return array{byName: array<string, list<Endpoint>>, contracts: list<Endpoint>}
     */
    private function declarations(string $root): array
    {
        $symbols = [];
        $contracts = [];
        foreach ($this->symbols->extract($root)->symbols as $symbol) {
            $endpoint = [
                'kind' => 'symbol',
                'id' => $symbol->name,
                'path' => $symbol->source->path,
                'line' => $symbol->line,
                'sha256' => $symbol->source->sha256,
                'role' => $symbol->kind->value,
            ];
            $symbols[strtolower($symbol->name)][] = $endpoint;
            if (SymbolKind::Interface === $symbol->kind) {
                $contracts[] = $endpoint;
            }
        }

        return ['byName' => $symbols, 'contracts' => $contracts];
    }

    /**
     * The links of the manifest that resolve, in order, with an issue for each other one.
     *
     * @param array<string, Endpoint> $files
     * @param array<string, list<Endpoint>> $symbols
     * @return array{links: list<Link>, issues: list<string>}
     */
    private function links(string $root, string $sha256, array $files, array $symbols): array
    {
        $links = [];
        $issues = [];
        $seen = [];
        foreach (array_map(fn(mixed $record): array|string => $this->link($record, $files, $symbols), $this->records($root, $sha256)) as $index => $link) {
            if (\is_string($link)) {
                $issues[] = 'Link ' . ($index + 1) . ': ' . $link;

                continue;
            }
            $key = $link['from']['kind'] . ':' . $link['from']['id'] . "\0" . $link['relation'] . "\0" . $link['to']['kind'] . ':' . $link['to']['id'];
            if (isset($seen[$key])) {
                $issues[] = 'Link ' . ($index + 1) . ': duplicate link.';

                continue;
            }
            $seen[$key] = true;
            $links[] = $link;
        }

        return ['links' => $links, 'issues' => $issues];
    }

    /**
     * The link records of the manifest, read from the bytes the inventory hashed.
     *
     * @return list<mixed>
     */
    private function records(string $root, string $sha256): array
    {
        $bytes = file_get_contents($root . '/' . self::MANIFEST);
        if (false === $bytes || hash('sha256', $bytes) !== $sha256) {
            throw UnreadableDocumentationTraceabilityException::manifestUnreadable();
        }
        $manifest = DocumentationJsonFields::of(json_decode($bytes, true, 512, JSON_THROW_ON_ERROR));
        $links = $manifest?->list('links');
        if ('1.0' !== $manifest?->value('schemaVersion') || null === $links) {
            throw InvalidDocumentationTraceabilityManifestException::schemaMismatch();
        }

        return $links;
    }

    /**
     * The link a manifest record declares, or the reason it cannot be kept.
     *
     * @param array<string, Endpoint> $files
     * @param array<string, list<Endpoint>> $symbols
     * @return Link|string
     */
    private function link(mixed $record, array $files, array $symbols): array|string
    {
        $fields = DocumentationJsonFields::of($record);
        $relation = $fields?->value('relation');
        if (! $fields instanceof DocumentationJsonFields || ! \in_array($relation, self::RELATIONS, true)) {
            return 'invalid relation.';
        }
        $from = $this->resolve($fields->value('from'), $files, $symbols);
        $to = $this->resolve($fields->value('to'), $files, $symbols);
        if (null === $from || null === $to) {
            return 'unresolved or ambiguous endpoint.';
        }
        if ($from === $to) {
            return 'identical endpoints.';
        }

        return ['relation' => $relation, 'from' => $from, 'to' => $to];
    }

    /**
     * @param array<string, Endpoint> $files
     * @param array<string, list<Endpoint>> $symbols
     * @return Endpoint|null
     */
    private function resolve(mixed $reference, array $files, array $symbols): ?array
    {
        $fields = DocumentationJsonFields::of($reference);
        $id = $fields?->string('id');
        if (null === $id) {
            return null;
        }

        return match ($fields?->value('kind')) {
            'file' => $files[$id] ?? null,
            'symbol' => $this->symbol($symbols, $id),
            default => null,
        };
    }

    /**
     * The one symbol declared under a name, in any case and without a leading backslash.
     *
     * @param array<string, list<Endpoint>> $symbols
     * @return Endpoint|null
     */
    private function symbol(array $symbols, string $name): ?array
    {
        $matches = $symbols[strtolower(ltrim($name, '\\'))] ?? [];

        return 1 === \count($matches) ? $matches[0] : null;
    }
}
