<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\AdmittedExport;
use KaririCode\Devkit\Documentation\ApiStatus;
use KaririCode\Devkit\Documentation\PortalCatalog;
use KaririCode\Devkit\Documentation\PortalComponent;
use KaririCode\Devkit\Documentation\PortalPageKind;
use KaririCode\Devkit\Documentation\PortalRoute;
use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\Documentation\SymbolIdentity;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Framework-independent portal navigation from admitted knowledge artifacts.
 * Content is not rendered or fetched. All route segments are generated here.
 *
 * @internal
 */
final class DocumentationPortalCatalog
{
    /** The indexes of a component beside its overview. */
    private const array INDEXES = [PortalPageKind::Api, PortalPageKind::Architecture, PortalPageKind::Traceability, PortalPageKind::Evidence];

    /** @param list<string> $artifacts */
    public function build(array $artifacts, bool $publication = true): PortalCatalog
    {
        $issues = [];
        $exports = new DocumentationKnowledgeIntegrity()->admit($artifacts, $publication, $issues);
        ksort($exports, SORT_STRING);
        $components = [];
        $routes = [];
        foreach ($exports as $export) {
            $component = $this->component($export);
            $components[] = new PortalComponent($export, $component->version, $component->prefix . '/');
            foreach ($this->pages($component, $export, $issues) as $page) {
                $routes[] = $this->route($component, $page);
            }
        }
        usort($routes, static fn(PortalRoute $left, PortalRoute $right): int => strcmp($left->path, $right->path));

        return new PortalCatalog($publication, $components, $routes, [...$issues, ...$this->duplicates($routes)]);
    }

    /**
     * Place an admitted export under its package, at its tag, else its revision,
     * else the digest of the artifact.
     */
    private function component(AdmittedExport $export): DocumentationPortalComponent
    {
        $package = $export->package;
        $version = $export->tag->name ?? $export->revision->digits ?? 'snapshot-' . $export->sha256->digits;

        return new DocumentationPortalComponent($package, $version, '/components/' . rawurlencode($package->vendor) . '/' . rawurlencode($package->project) . '/' . rawurlencode($version));
    }

    /**
     * The pages of an admitted component: its indexes, then its documents and its API.
     *
     * @param list<string> $issues
     * @return list<DocumentationPortalPage>
     */
    private function pages(DocumentationPortalComponent $component, AdmittedExport $export, array &$issues): array
    {
        $pages = [new DocumentationPortalPage($component->prefix . '/', PortalPageKind::Overview, $component->package->name)];
        foreach (self::INDEXES as $kind) {
            $pages[] = new DocumentationPortalPage($component->prefix . '/' . $kind->value . '/', $kind, ucfirst($kind->value));
        }
        $sections = DocumentationJsonFields::of(DocumentationJsonFields::of(json_decode($export->bytes, true, flags: JSON_THROW_ON_ERROR))?->value('sections'));
        if (! $sections instanceof DocumentationJsonFields) {
            $issues[] = 'Invalid portal section projection: ' . $component->package->name;

            return $pages;
        }

        return [...$pages, ...$this->documents($sections->value('inventory'), $export, $component->prefix), ...$this->api($sections->value('declarations'), $export, $component->prefix)];
    }

    /** @return list<DocumentationPortalPage> */
    private function documents(mixed $inventory, AdmittedExport $export, string $prefix): array
    {
        $rows = Decoded::array(DocumentationJsonFields::of($inventory)?->value('sources')) ?? [];

        return array_values(array_filter(array_map(fn(mixed $row): ?DocumentationPortalPage => $this->document($this->source($row, $export), $prefix), $rows)));
    }

    /** A source as the inventory of an export states it; null when it has a role that no source has. */
    private function source(mixed $row, AdmittedExport $export): ?Source
    {
        $fields = DocumentationJsonFields::of($row);
        $path = $fields?->string('path') ?? '';
        $sha256 = $export->sources[$path] ?? null;
        $role = SourceRole::tryFrom($fields?->string('role') ?? '');

        return $sha256 instanceof Sha256 && $role instanceof SourceRole ? new Source($path, $role, $sha256) : null;
    }

    /** The page of a Markdown source that the portal shows as a document; null for any other source. */
    private function document(?Source $source, string $prefix): ?DocumentationPortalPage
    {
        $kind = $source instanceof Source ? PortalPageKind::ofDocument($source->role) : null;
        if (! $source instanceof Source || ! $kind instanceof PortalPageKind || ! $source->isMarkdown()) {
            return null;
        }

        return new DocumentationPortalPage($prefix . '/documents/' . Sha256::of($source->path)->digits . '/', $kind, $source->path, source: $source->path, sha256: $source->sha256, locale: $this->locale($source->path));
    }

    /** The locale a document path names, if any. */
    private function locale(string $path): ?string
    {
        return match ($path) {
            'README.md' => 'en',
            'README.pt-br.md' => 'pt-BR',
            default => str_ends_with(strtolower($path), '.pt-br.md') ? 'pt-BR' : (str_ends_with(strtolower($path), '.en.md') ? 'en' : null),
        };
    }

    /** @return list<DocumentationPortalPage> */
    private function api(mixed $declarations, AdmittedExport $export, string $prefix): array
    {
        $fields = DocumentationJsonFields::of($declarations);
        $symbols = $this->publicSymbols(Decoded::array($fields?->value('symbols')) ?? [], $export->symbols);
        $surfaces = Decoded::array($fields?->value('apiSurfaces')) ?? [];

        return array_values(array_filter(array_map(fn(mixed $surface): ?DocumentationPortalPage => $this->apiPage($surface, $symbols, $prefix), $surfaces)));
    }

    /**
     * The declarations that are not internal and share their name with no other one, by lowercase name.
     *
     * @param array<array-key, mixed> $rows
     * @param list<SymbolIdentity> $symbols The identities of the same declarations
     * @return array<string, SymbolIdentity>
     */
    private function publicSymbols(array $rows, array $symbols): array
    {
        $owners = [];
        foreach ($symbols as $symbol) {
            $owners[strtolower($symbol->name)][] = $symbol;
        }
        $public = [];
        foreach (array_map(DocumentationJsonFields::of(...), $rows) as $row) {
            $name = strtolower($row?->string('name') ?? '');
            $matches = $owners[$name] ?? [];
            if (1 === \count($matches) && false === $row?->value('internal')) {
                $public[$name] = $matches[0];
            }
        }

        return $public;
    }

    /**
     * The page of an API surface that shows a public declaration as API in its first item; null for any other surface.
     *
     * @param array<string, SymbolIdentity> $symbols By lowercase name
     */
    private function apiPage(mixed $surface, array $symbols, string $prefix): ?DocumentationPortalPage
    {
        $fields = DocumentationJsonFields::of($surface);
        $name = $fields?->string('name');
        $items = Decoded::array($fields?->value('items'));
        if (null === $name || null === $items) {
            return null;
        }
        $key = strtolower($name);
        $symbol = $symbols[$key] ?? null;
        $kind = $symbol instanceof SymbolIdentity ? $this->apiKind($items[0] ?? null, $symbol->name) : null;
        if (! $symbol instanceof SymbolIdentity || ! $kind instanceof PortalPageKind) {
            return null;
        }

        return new DocumentationPortalPage($prefix . '/api/' . Sha256::of($key)->digits . '/', $kind, $name, $symbol->path, $symbol->sha256, $symbol->line);
    }

    /** The kind of page for a symbol whose surface shows it as API in its first item; null for any other symbol. */
    private function apiKind(mixed $item, string $symbol): ?PortalPageKind
    {
        $fields = DocumentationJsonFields::of($item);
        $status = ApiStatus::tryFrom($fields?->string('status') ?? '');

        return $status instanceof ApiStatus && $symbol === $fields?->value('name') ? PortalPageKind::ofDeclaration($status) : null;
    }

    private function route(DocumentationPortalComponent $component, DocumentationPortalPage $page): PortalRoute
    {
        return new PortalRoute($page->path, $component->package, $component->version, $page->kind, $page->title, $page->source, $page->sha256, $page->line, $page->locale);
    }

    /**
     * An issue for each route whose path repeats the one before it.
     *
     * @param list<PortalRoute> $routes In the order of their paths
     * @return list<string>
     */
    private function duplicates(array $routes): array
    {
        $issues = [];
        $previous = null;
        foreach ($routes as $route) {
            if ($previous === $route->path) {
                $issues[] = 'Duplicate portal route: ' . $route->path;
            }
            $previous = $route->path;
        }

        return $issues;
    }
}
