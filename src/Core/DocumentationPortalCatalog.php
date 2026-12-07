<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Framework-independent portal navigation from admitted knowledge artifacts.
 * Content is not rendered or fetched. All route segments are generated here.
 *
 * @phpstan-type Route array{path: string, package: string, version: string, kind: string, title: string, source: ?string, sha256: ?string, line: ?int, locale: ?string}
 * @phpstan-type Component array{package: string, version: string, revision: ?string, tag: ?string, artifactSha256: string, route: string}
 */
final class DocumentationPortalCatalog
{
    /**
     * @param list<string> $artifacts
     * @return array{schemaVersion: string, publicationRequired: bool, components: list<Component>, routes: list<Route>, search: list<array{path: string, title: string, kind: string, package: string, version: string}>, passed: bool, issues: list<string>}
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
            $version = $inspection['tag'] ?? $inspection['revision'] ?? 'snapshot-' . $digest;
            $segments = explode('/', $package);
            $prefix = '/components/' . rawurlencode($segments[0]) . '/' . rawurlencode($segments[1]) . '/' . rawurlencode($version);
            $components[$package] = [
                'package' => $package,
                'version' => $version,
                'revision' => $inspection['revision'],
                'tag' => $inspection['tag'],
                'artifactSha256' => $digest,
                'route' => $prefix . '/',
            ];
            foreach (['overview', 'api', 'architecture', 'traceability', 'evidence'] as $kind) {
                $path = 'overview' === $kind ? $prefix . '/' : $prefix . '/' . $kind . '/';
                $routes[] = $this->route($path, $package, $version, $kind, 'overview' === $kind ? $package : ucfirst($kind));
            }

            $data = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
            if (! \is_array($data) || ! \is_array($data['sections'] ?? null)) {
                $issues[] = 'Invalid portal section projection: ' . $package;

                continue;
            }
            $inventory = $data['sections']['inventory'] ?? null;
            $declarations = $data['sections']['declarations'] ?? null;
            array_push($routes, ...$this->documents($inventory, $prefix, $package, $version));
            array_push($routes, ...$this->api($declarations, $prefix, $package, $version));
        }
        ksort($components, SORT_STRING);
        usort($routes, static fn (array $left, array $right): int => strcmp($left['path'], $right['path']));
        $search = [];
        $previous = null;
        foreach ($routes as $route) {
            if ($previous === $route['path']) {
                $issues[] = 'Duplicate portal route: ' . $route['path'];
            }
            $previous = $route['path'];
            $search[] = ['path' => $route['path'], 'title' => $route['title'], 'kind' => $route['kind'], 'package' => $route['package'], 'version' => $route['version']];
        }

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

    /** @return list<Route> */
    private function documents(mixed $inventory, string $prefix, string $package, string $version): array
    {
        if (! \is_array($inventory) || ! \is_array($inventory['sources'] ?? null)) {
            return [];
        }

        $routes = [];
        foreach ($inventory['sources'] as $source) {
            if (! \is_array($source) || ! \is_string($source['path'] ?? null) || ! \is_string($source['sha256'] ?? null) || ! \is_string($source['role'] ?? null) || ! \in_array($source['role'], ['overview', 'translation', 'document', 'specification', 'decision'], true) || 'md' !== strtolower(pathinfo($source['path'], PATHINFO_EXTENSION))) {
                continue;
            }
            $path = $source['path'];
            $locale = match ($path) {
                'README.md' => 'en',
                'README.pt-br.md' => 'pt-BR',
                default => str_ends_with(strtolower($path), '.pt-br.md') ? 'pt-BR' : (str_ends_with(strtolower($path), '.en.md') ? 'en' : null),
            };
            $routes[] = $this->route($prefix . '/documents/' . hash('sha256', $path) . '/', $package, $version, $source['role'], $path, $path, $source['sha256'], null, $locale);
        }

        return $routes;
    }

    /** @return list<Route> */
    private function api(mixed $declarations, string $prefix, string $package, string $version): array
    {
        if (! \is_array($declarations) || ! \is_array($declarations['symbols'] ?? null) || ! \is_array($declarations['apiSurfaces'] ?? null)) {
            return [];
        }
        $owners = [];
        foreach ($declarations['symbols'] as $symbol) {
            if (\is_array($symbol) && \is_string($symbol['name'] ?? null)) {
                $owners[strtolower($symbol['name'])][] = $symbol;
            }
        }
        $routes = [];
        foreach ($declarations['apiSurfaces'] as $surface) {
            if (! \is_array($surface) || ! \is_string($surface['name'] ?? null) || ! \is_array($surface['items'] ?? null)) {
                continue;
            }
            $matches = $owners[strtolower($surface['name'])] ?? [];
            if (1 !== \count($matches)) {
                continue;
            }
            $symbol = $matches[0];
            if (false !== ($symbol['internal'] ?? null) || ! \is_string($symbol['path'] ?? null) || ! \is_string($symbol['sha256'] ?? null) || ! \is_int($symbol['line'] ?? null)) {
                continue;
            }
            $item = $surface['items'][0] ?? null;
            if (! \is_array($item) || $symbol['name'] !== ($item['name'] ?? null) || ! \in_array($item['status'] ?? null, ['explicit-api', 'candidate'], true)) {
                continue;
            }
            $name = $surface['name'];
            $routes[] = $this->route($prefix . '/api/' . hash('sha256', strtolower($name)) . '/', $package, $version, 'api-' . $item['status'], $name, $symbol['path'], $symbol['sha256'], $symbol['line']);
        }

        return $routes;
    }

    /** @return Route */
    private function route(string $path, string $package, string $version, string $kind, string $title, ?string $source = null, ?string $sha256 = null, ?int $line = null, ?string $locale = null): array
    {
        return [
            'path' => $path,
            'package' => $package,
            'version' => $version,
            'kind' => $kind,
            'title' => $title,
            'source' => $source,
            'sha256' => $sha256,
            'line' => $line,
            'locale' => $locale,
        ];
    }
}
