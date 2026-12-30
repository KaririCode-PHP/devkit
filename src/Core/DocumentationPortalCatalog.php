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
            foreach ($this->pages($component, $export->bytes, $issues) as $page) {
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
        $version = $export->tag ?? $export->revision ?? 'snapshot-' . $export->sha256;
        $segments = explode('/', $export->package);

        return new DocumentationPortalComponent($export->package, $version, '/components/' . rawurlencode($segments[0]) . '/' . rawurlencode($segments[1]) . '/' . rawurlencode($version));
    }

    /**
     * The pages of an admitted component: its indexes, then its documents and its API.
     *
     * @param list<string> $issues
     * @return list<DocumentationPortalPage>
     */
    private function pages(DocumentationPortalComponent $component, string $bytes, array &$issues): array
    {
        $pages = [new DocumentationPortalPage($component->prefix . '/', PortalPageKind::Overview, $component->package)];
        foreach (self::INDEXES as $kind) {
            $pages[] = new DocumentationPortalPage($component->prefix . '/' . $kind->value . '/', $kind, ucfirst($kind->value));
        }
        $sections = DocumentationJsonFields::of(DocumentationJsonFields::of(json_decode($bytes, true, flags: JSON_THROW_ON_ERROR))?->value('sections'));
        if (! $sections instanceof DocumentationJsonFields) {
            $issues[] = 'Invalid portal section projection: ' . $component->package;

            return $pages;
        }

        return [...$pages, ...$this->documents($sections->value('inventory'), $component->prefix), ...$this->api($sections->value('declarations'), $component->prefix)];
    }

    /** @return list<DocumentationPortalPage> */
    private function documents(mixed $inventory, string $prefix): array
    {
        $sources = Decoded::array(DocumentationJsonFields::of($inventory)?->value('sources')) ?? [];

        return array_values(array_filter(array_map(fn(mixed $row): ?DocumentationPortalPage => $this->document($this->source($row), $prefix), $sources)));
    }

    /** A source as the inventory of an export states it; null when it lacks a part, or has a role that no source has. */
    private function source(mixed $row): ?Source
    {
        $fields = DocumentationJsonFields::of($row);
        $path = $fields?->string('path');
        $sha256 = $fields?->string('sha256');
        $role = SourceRole::tryFrom($fields?->string('role') ?? '');

        return null === $path || null === $sha256 || ! $role instanceof SourceRole ? null : new Source($path, $role, $sha256);
    }

    /** The page of a Markdown source that the portal shows as a document; null for any other source. */
    private function document(?Source $source, string $prefix): ?DocumentationPortalPage
    {
        $kind = $source instanceof Source ? PortalPageKind::ofDocument($source->role) : null;
        if (! $source instanceof Source || ! $kind instanceof PortalPageKind || ! $source->isMarkdown()) {
            return null;
        }

        return new DocumentationPortalPage($prefix . '/documents/' . hash('sha256', $source->path) . '/', $kind, $source->path, source: $source->path, sha256: $source->sha256, locale: $this->locale($source->path));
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
    private function api(mixed $declarations, string $prefix): array
    {
        $fields = DocumentationJsonFields::of($declarations);
        $symbols = Decoded::array($fields?->value('symbols'));
        $surfaces = Decoded::array($fields?->value('apiSurfaces'));
        if (null === $symbols || null === $surfaces) {
            return [];
        }
        $owners = $this->owners($symbols);

        return array_values(array_filter(array_map(fn(mixed $surface): ?DocumentationPortalPage => $this->apiPage($surface, $owners, $prefix), $surfaces)));
    }

    /**
     * The declared symbols by lowercase name.
     *
     * @param array<array-key, mixed> $symbols
     * @return array<string, non-empty-list<DocumentationJsonFields>>
     */
    private function owners(array $symbols): array
    {
        $owners = [];
        foreach (array_map(DocumentationJsonFields::of(...), $symbols) as $symbol) {
            $name = $symbol?->string('name');
            if ($symbol instanceof DocumentationJsonFields && null !== $name) {
                $owners[strtolower($name)][] = $symbol;
            }
        }

        return $owners;
    }

    /**
     * The page of an API surface whose name has one owner that its first item shows as API;
     * null for any other surface.
     *
     * @param array<string, non-empty-list<DocumentationJsonFields>> $owners
     */
    private function apiPage(mixed $surface, array $owners, string $prefix): ?DocumentationPortalPage
    {
        $fields = DocumentationJsonFields::of($surface);
        $name = $fields?->string('name');
        $items = Decoded::array($fields?->value('items'));
        if (null === $name || null === $items) {
            return null;
        }
        $matches = $owners[strtolower($name)] ?? [];
        $symbol = 1 === \count($matches) ? $this->publicSymbol($matches[0]) : null;
        $kind = $symbol instanceof SymbolIdentity ? $this->apiKind($items[0] ?? null, $symbol->name) : null;
        if (! $symbol instanceof SymbolIdentity || ! $kind instanceof PortalPageKind) {
            return null;
        }

        return new DocumentationPortalPage($prefix . '/api/' . hash('sha256', strtolower($name)) . '/', $kind, $name, $symbol->path, $symbol->sha256, $symbol->line);
    }

    /** The identity of a symbol that is not internal; null otherwise. */
    private function publicSymbol(DocumentationJsonFields $symbol): ?SymbolIdentity
    {
        $name = $symbol->string('name');
        $path = $symbol->string('path');
        $sha256 = $symbol->string('sha256');
        $line = $symbol->int('line');
        if (false !== $symbol->value('internal') || null === $name || null === $path || null === $sha256 || null === $line) {
            return null;
        }

        return new SymbolIdentity($name, $path, $sha256, $line);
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
