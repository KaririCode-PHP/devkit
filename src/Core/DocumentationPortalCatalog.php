<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Framework-independent portal navigation from admitted knowledge artifacts.
 * Content is not rendered or fetched. All route segments are generated here.
 *
 * @internal
 *
 * @phpstan-import-type Inspection from DocumentationKnowledgeIntegrity
 * @phpstan-type Route array{path: string, package: string, version: string, kind: string, title: string, source: ?string, sha256: ?string, line: ?int, locale: ?string}
 * @phpstan-type Component array{package: string, version: string, revision: ?string, tag: ?string, artifactSha256: string, route: string}
 * @phpstan-type Search array{path: string, title: string, kind: string, package: string, version: string}
 */
final class DocumentationPortalCatalog
{
    private const array DOCUMENT_ROLES = ['overview', 'translation', 'document', 'specification', 'decision'];

    /**
     * @param list<string> $artifacts
     * @return array{schemaVersion: string, publicationRequired: bool, components: list<Component>, routes: list<Route>, search: list<Search>, passed: bool, issues: list<string>}
     */
    public function build(array $artifacts, bool $publication = true): array
    {
        $components = [];
        $routes = [];
        $issues = [];
        $inspector = new DocumentationKnowledgeIntegrity();
        foreach ($artifacts as $position => $bytes) {
            $inspection = $inspector->inspect($bytes);
            $package = $inspection['package'];
            if (! $inspection['passed'] || null === $package || ($publication && ! $inspection['publicationEligible'])) {
                $issues[] = 'Artifact ' . ($position + 1) . ': not admitted.';
                array_push($issues, ...$inspection['issues']);

                continue;
            }
            if (isset($components[$package])) {
                $issues[] = 'Duplicate component: ' . $package;

                continue;
            }
            $digest = hash('sha256', $bytes);
            $component = $this->component($package, $inspection, $digest);
            $components[$package] = [
                'package' => $package,
                'version' => $component->version,
                'revision' => $inspection['revision'],
                'tag' => $inspection['tag'],
                'artifactSha256' => $digest,
                'route' => $component->prefix . '/',
            ];
            array_push($routes, ...$this->routes($component, $bytes, $issues));
        }
        ksort($components, SORT_STRING);
        usort(
            $routes,
            /**
             * @param array{path: string, ...} $left
             * @param array{path: string, ...} $right
             */
            static fn(array $left, array $right): int => strcmp($left['path'], $right['path']),
        );
        $search = $this->search($routes, $issues);

        return [
            'schemaVersion' => '1.0',
            'publicationRequired' => $publication,
            'components' => array_values($components),
            'routes' => $routes,
            'search' => $search,
            'passed' => [] === $issues && [] !== $components,
            'issues' => $issues,
        ];
    }

    /**
     * Place an admitted export under its package, at its tag, else its revision,
     * else the digest of the artifact.
     *
     * @param Inspection $inspection
     */
    private function component(string $package, array $inspection, string $digest): DocumentationPortalComponent
    {
        $version = $inspection['tag'] ?? $inspection['revision'] ?? 'snapshot-' . $digest;
        $segments = explode('/', $package);

        return new DocumentationPortalComponent($package, $version, '/components/' . rawurlencode($segments[0]) . '/' . rawurlencode($segments[1]) . '/' . rawurlencode($version));
    }

    /**
     * The routes of an admitted component: the fixed ones, then its documents and its API.
     *
     * @param list<string> $issues
     * @return list<Route>
     */
    private function routes(DocumentationPortalComponent $component, string $bytes, array &$issues): array
    {
        $routes = $this->fixedRoutes($component);
        $sections = DocumentationJsonFields::of(json_decode($bytes, true, 512, JSON_THROW_ON_ERROR))?->array('sections');
        if (null === $sections) {
            $issues[] = 'Invalid portal section projection: ' . $component->package;

            return $routes;
        }

        return [...$routes, ...$this->documents($sections['inventory'] ?? null, $component), ...$this->api($sections['declarations'] ?? null, $component)];
    }

    /**
     * The overview of a component and its API, architecture, traceability and evidence indexes.
     *
     * @return list<Route>
     */
    private function fixedRoutes(DocumentationPortalComponent $component): array
    {
        $routes = [];
        foreach (['overview', 'api', 'architecture', 'traceability', 'evidence'] as $kind) {
            $page = 'overview' === $kind
                ? new DocumentationPortalPage($component->prefix . '/', $kind, $component->package)
                : new DocumentationPortalPage($component->prefix . '/' . $kind . '/', $kind, ucfirst($kind));
            $routes[] = $this->route($component, $page);
        }

        return $routes;
    }

    /** @return list<Route> */
    private function documents(mixed $inventory, DocumentationPortalComponent $component): array
    {
        $sources = DocumentationJsonFields::of($inventory)?->array('sources');
        if (null === $sources) {
            return [];
        }

        $routes = [];
        foreach (array_map($this->document(...), $sources) as $document) {
            if (null !== $document) {
                $path = $document['path'];
                $routes[] = $this->route($component, new DocumentationPortalPage(
                    $component->prefix . '/documents/' . hash('sha256', $path) . '/',
                    $document['role'],
                    $path,
                    source: $path,
                    sha256: $document['sha256'],
                    locale: $this->locale($path),
                ));
            }
        }

        return $routes;
    }

    /**
     * The path, digest and role of a Markdown source the portal shows as a document;
     * null for any other source.
     *
     * @return array{path: string, sha256: string, role: string}|null
     */
    private function document(mixed $source): ?array
    {
        $fields = DocumentationJsonFields::of($source);
        $path = $fields?->string('path');
        $sha256 = $fields?->string('sha256');
        $role = $fields?->value('role');
        if (null === $path || null === $sha256 || ! \in_array($role, self::DOCUMENT_ROLES, true) || 'md' !== strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            return null;
        }

        return ['path' => $path, 'sha256' => $sha256, 'role' => $role];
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

    /** @return list<Route> */
    private function api(mixed $declarations, DocumentationPortalComponent $component): array
    {
        $fields = DocumentationJsonFields::of($declarations);
        $symbols = $fields?->array('symbols');
        $surfaces = $fields?->array('apiSurfaces');
        if (null === $symbols || null === $surfaces) {
            return [];
        }
        $owners = $this->owners($symbols);
        $routes = [];
        foreach (array_map(fn(mixed $surface): ?DocumentationPortalPage => $this->apiPage($surface, $owners, $component->prefix), $surfaces) as $page) {
            if ($page instanceof DocumentationPortalPage) {
                $routes[] = $this->route($component, $page);
            }
        }

        return $routes;
    }

    /**
     * The declared symbols by lowercase name.
     *
     * @param array<array-key, mixed> $symbols
     * @return array<string, non-empty-list<array<array-key, mixed>>>
     */
    private function owners(array $symbols): array
    {
        $owners = [];
        foreach (Decoded::arrays($symbols) as $symbol) {
            $name = Decoded::string($symbol['name'] ?? null);
            if (null !== $name) {
                $owners[strtolower($name)][] = $symbol;
            }
        }

        return $owners;
    }

    /**
     * The page of an API surface whose name has one owner that its first item shows as API;
     * null for any other surface.
     *
     * @param array<string, non-empty-list<array<array-key, mixed>>> $owners
     */
    private function apiPage(mixed $surface, array $owners, string $prefix): ?DocumentationPortalPage
    {
        $fields = DocumentationJsonFields::of($surface);
        $name = $fields?->string('name');
        $items = $fields?->array('items');
        if (null === $name || null === $items) {
            return null;
        }
        $matches = $owners[strtolower($name)] ?? [];
        if (1 !== \count($matches)) {
            return null;
        }
        $location = $this->location($matches[0]);
        $status = $this->apiStatus($items, $matches[0]);
        if (null === $location || null === $status) {
            return null;
        }

        return new DocumentationPortalPage(
            $prefix . '/api/' . hash('sha256', strtolower($name)) . '/',
            'api-' . $status,
            $name,
            source: $location['path'],
            sha256: $location['sha256'],
            line: $location['line'],
        );
    }

    /**
     * The file, digest and line of a symbol that is not internal; null otherwise.
     *
     * @param array<array-key, mixed> $symbol
     * @return array{path: string, sha256: string, line: int}|null
     */
    private function location(array $symbol): ?array
    {
        $fields = new DocumentationJsonFields($symbol);
        $path = $fields->string('path');
        $sha256 = $fields->string('sha256');
        $line = $fields->int('line');
        if (false !== $fields->value('internal') || null === $path || null === $sha256 || null === $line) {
            return null;
        }

        return ['path' => $path, 'sha256' => $sha256, 'line' => $line];
    }

    /**
     * The status of the first item of a surface when that item is the symbol itself,
     * as explicit API or as a candidate; null otherwise.
     *
     * @param array<array-key, mixed> $items
     * @param array<array-key, mixed> $symbol
     */
    private function apiStatus(array $items, array $symbol): ?string
    {
        $item = DocumentationJsonFields::of($items[0] ?? null);
        $status = $item?->value('status');
        if (! $item instanceof DocumentationJsonFields || $symbol['name'] !== $item->value('name') || ! \in_array($status, ['explicit-api', 'candidate'], true)) {
            return null;
        }

        return $status;
    }

    /** @return Route */
    private function route(DocumentationPortalComponent $component, DocumentationPortalPage $page): array
    {
        return [
            'path' => $page->path,
            'package' => $component->package,
            'version' => $component->version,
            'kind' => $page->kind,
            'title' => $page->title,
            'source' => $page->source,
            'sha256' => $page->sha256,
            'line' => $page->line,
            'locale' => $page->locale,
        ];
    }

    /**
     * The search index of the sorted routes. A route whose path repeats the one before it
     * is reported as a duplicate.
     *
     * @param list<Route> $routes
     * @param list<string> $issues
     * @return list<Search>
     */
    private function search(array $routes, array &$issues): array
    {
        $search = [];
        $previous = null;
        foreach ($routes as $route) {
            if ($previous === $route['path']) {
                $issues[] = 'Duplicate portal route: ' . $route['path'];
            }
            $previous = $route['path'];
            $search[] = ['path' => $route['path'], 'title' => $route['title'], 'kind' => $route['kind'], 'package' => $route['package'], 'version' => $route['version']];
        }

        return $search;
    }
}
