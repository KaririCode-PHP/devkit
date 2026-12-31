<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\Endpoint;
use KaririCode\Devkit\Documentation\EndpointKind;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Documentation\Symbol;
use KaririCode\Devkit\Documentation\SymbolIndex;
use KaririCode\Devkit\Documentation\SymbolKind;
use KaririCode\Devkit\Documentation\Traceability;
use KaririCode\Devkit\Documentation\TraceLink;
use KaririCode\Devkit\Documentation\TraceLinkProblem;
use KaririCode\Devkit\Documentation\TraceRelation;
use KaririCode\Devkit\Exception\InvalidDocumentationTraceabilityManifestException;
use KaririCode\Devkit\Exception\UnreadableDocumentationTraceabilityException;

/**
 * Reads the links that docs/traceability.json declares between the documents, the code and the tests of a project, and
 * keeps those whose two ends the project has. A link that does not hold is an issue.
 *
 * @internal
 */
final readonly class DocumentationTraceability
{
    private const string MANIFEST = 'docs/traceability.json';

    /** The only schema version of the manifest. */
    private const string SCHEMA_VERSION = '1.0';

    /** The roles of the files that a link can name by their purpose. */
    private const array ROLES = [SourceRole::Specification, SourceRole::Decision, SourceRole::Evidence, SourceRole::Test];

    public function __construct(
        private DocumentationInventory $inventory = new DocumentationInventory(),
        private DocumentationSymbols $symbols = new DocumentationSymbols(),
    ) {}

    public function build(string $root, bool $required = false): Traceability
    {
        $files = [];
        foreach ($this->inventory->discover($root)->sources as $source) {
            $files[$source->path] = $source;
        }
        $symbols = $this->symbols->extract($root)->symbols;
        $manifest = $files[self::MANIFEST] ?? null;
        $issues = null === $manifest && $required ? ['Missing required traceability manifest: ' . self::MANIFEST] : [];
        $links = null === $manifest ? [] : $this->links($this->records($root, $manifest), $files, new SymbolIndex($symbols), $issues);

        return new Traceability(
            manifestSha256: $manifest?->sha256,
            sources: array_map(Endpoint::ofSource(...), array_values(array_filter($files, static fn(Source $source): bool => \in_array($source->role, self::ROLES, true)))),
            contracts: array_map(Endpoint::ofSymbol(...), array_values(array_filter($symbols, static fn(Symbol $symbol): bool => SymbolKind::Interface === $symbol->kind))),
            links: $links,
            issues: $issues,
        );
    }

    /**
     * The link records of the manifest, read from the bytes the inventory hashed.
     *
     * @return list<mixed>
     */
    private function records(string $root, Source $source): array
    {
        $bytes = @file_get_contents($root . '/' . self::MANIFEST);
        if (false === $bytes || ! $source->matches($bytes)) {
            throw UnreadableDocumentationTraceabilityException::manifestUnreadable();
        }
        $manifest = DocumentationJsonFields::of(json_decode($bytes, true, flags: JSON_THROW_ON_ERROR));
        $links = $manifest?->list('links');
        if (self::SCHEMA_VERSION !== $manifest?->value('schemaVersion') || null === $links) {
            throw InvalidDocumentationTraceabilityManifestException::schemaMismatch();
        }

        return $links;
    }

    /**
     * The records that resolve to a link, in order, with an issue for each other one.
     *
     * @param list<mixed> $records
     * @param array<string, Source> $files
     * @param list<string> $issues
     * @return list<TraceLink>
     */
    private function links(array $records, array $files, SymbolIndex $symbols, array &$issues): array
    {
        $links = [];
        $seen = [];
        foreach (array_map(fn(mixed $record): TraceLink|TraceLinkProblem => $this->link($record, $files, $symbols), $records) as $index => $link) {
            if ($link instanceof TraceLink && isset($seen[$link->key()])) {
                $link = TraceLinkProblem::Duplicate;
            }
            if ($link instanceof TraceLinkProblem) {
                $issues[] = 'Link ' . ($index + 1) . ': ' . $link->value;

                continue;
            }
            $seen[$link->key()] = true;
            $links[] = $link;
        }

        return $links;
    }

    /**
     * The link a manifest record declares, or the reason it cannot be kept.
     *
     * @param array<string, Source> $files
     */
    private function link(mixed $record, array $files, SymbolIndex $symbols): TraceLink|TraceLinkProblem
    {
        $fields = DocumentationJsonFields::of($record);
        $relation = TraceRelation::tryFrom($fields?->string('relation') ?? '');
        if (! $fields instanceof DocumentationJsonFields || ! $relation instanceof TraceRelation) {
            return TraceLinkProblem::InvalidRelation;
        }
        $from = $this->resolve($fields->value('from'), $files, $symbols);
        $to = $this->resolve($fields->value('to'), $files, $symbols);
        if (! $from instanceof Endpoint || ! $to instanceof Endpoint) {
            return TraceLinkProblem::UnresolvedEndpoint;
        }
        if ($from->equals($to)) {
            return TraceLinkProblem::IdenticalEndpoints;
        }

        return new TraceLink($relation, $from, $to);
    }

    /** @param array<string, Source> $files */
    private function resolve(mixed $reference, array $files, SymbolIndex $symbols): ?Endpoint
    {
        $fields = DocumentationJsonFields::of($reference);
        $id = $fields?->string('id');
        if (null === $id) {
            return null;
        }

        return match (EndpointKind::tryFrom($fields?->string('kind') ?? '')) {
            EndpointKind::File => isset($files[$id]) ? Endpoint::ofSource($files[$id]) : null,
            EndpointKind::Symbol => $this->symbol($symbols, $id),
            null => null,
        };
    }

    /** The one declaration of a name, in any case and without a leading backslash. */
    private function symbol(SymbolIndex $symbols, string $name): ?Endpoint
    {
        $matches = $symbols->named(ltrim($name, '\\'));

        return 1 === \count($matches) ? Endpoint::ofSymbol($matches[0]) : null;
    }
}
