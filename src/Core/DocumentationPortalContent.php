<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use RuntimeException;

/**
 * Hydrate a single admitted artifact against the exact local source inventory.
 * No PHP, Markdown or evidence payload is executed.
 *
 * @phpstan-import-type Route from DocumentationPortalCatalog
 */
final readonly class DocumentationPortalContent
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory())
    {
    }

    /** @return array<string, mixed> */
    public function build(string $root, string $bytes, bool $publication = true): array
    {
        $catalog = new DocumentationPortalCatalog()->build([$bytes], $publication);
        $issues = $catalog['issues'];
        $pages = [];
        $assets = [];
        if ($catalog['passed']) {
            $data = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
            if (! \is_array($data) || ! \is_array($data['sections'] ?? null)) {
                throw new RuntimeException('Invalid portal artifact.');
            }
            $sections = $data['sections'];
            $inventory = $this->inventory->discover($root);
            if ($inventory !== ($sections['inventory'] ?? null)) {
                $issues[] = 'Local source inventory does not match the admitted artifact.';
            } else {
                foreach ($catalog['routes'] as $route) {
                    $pages[] = ['route' => $route, 'content' => $this->content($root, $route, $sections, $issues)];
                }
                $assets = new DocumentationPortalAssets()->hydrate($root, $inventory['sources'], $issues);
                if ($inventory !== $this->inventory->discover($root)) {
                    $issues[] = 'Source inventory changed during portal hydration.';
                }
            }
        }

        return [
            'schemaVersion' => '1.0',
            'catalog' => $catalog,
            'pages' => [] === $issues ? $pages : [],
            'assets' => [] === $issues ? $assets : [],
            'passed' => $catalog['passed'] && [] === $issues,
            'issues' => $issues,
        ];
    }

    /**
     * @param Route $route
     * @param array<array-key, mixed> $sections
     * @param list<string> $issues
     * @return array<string, mixed>
     */
    private function content(string $root, array $route, array $sections, array &$issues): array
    {
        if (str_starts_with($route['kind'], 'api-')) {
            return $this->api($route, $sections['declarations'] ?? null, $issues);
        }
        if (null !== $route['source']) {
            $file = $root . '/' . $route['source'];
            $bytes = file_get_contents($file);
            if (false === $bytes || hash('sha256', $bytes) !== $route['sha256']) {
                $issues[] = 'Markdown source digest mismatch: ' . $route['source'];

                return [];
            }

            return ['format' => 'markdown', 'text' => $bytes];
        }

        return match ($route['kind']) {
            'architecture' => ['format' => 'architecture', 'report' => $sections['architecture'] ?? null],
            'traceability' => ['format' => 'traceability', 'report' => $sections['traceability'] ?? null],
            'evidence' => ['format' => 'evidence-index', 'sources' => $this->evidence($sections['inventory'] ?? null)],
            default => ['format' => 'navigation'],
        };
    }

    /**
     * @param Route $route
     * @param list<string> $issues
     * @return array<string, mixed>
     */
    private function api(array $route, mixed $section, array &$issues): array
    {
        if (\is_array($section) && \is_array($section['symbols'] ?? null) && \is_array($section['apiSurfaces'] ?? null)) {
            foreach ($section['symbols'] as $symbol) {
                if (! \is_array($symbol) || $route['title'] !== ($symbol['name'] ?? null) || $route['source'] !== ($symbol['path'] ?? null) || $route['sha256'] !== ($symbol['sha256'] ?? null) || false !== ($symbol['internal'] ?? null)) {
                    continue;
                }
                foreach ($section['apiSurfaces'] as $surface) {
                    if (\is_array($surface) && $route['title'] === ($surface['name'] ?? null) && \is_array($surface['items'] ?? null)) {
                        $methods = $this->members($symbol['methods'] ?? null, $surface['items'], true);
                        $members = $this->members($symbol['members'] ?? null, $surface['items'], false);

                        return [
                            'format' => 'api-reference',
                            'name' => $route['title'],
                            'kind' => $symbol['kind'] ?? null,
                            'phpDoc' => $symbol['phpDoc'] ?? null,
                            'relationships' => $symbol['resolvedRelationships'] ?? null,
                            'methods' => $methods,
                            'members' => $members,
                        ];
                    }
                }
            }
        }
        $issues[] = 'Cannot project API declaration: ' . $route['title'];

        return [];
    }

    /**
     * @param array<array-key, mixed> $items
     * @return list<array{name: string, kind: string, line: int, status: string, signature: ?string, phpDoc: ?string}>
     */
    private function members(mixed $declarations, array $items, bool $methods): array
    {
        $rows = [];
        if (! \is_array($declarations)) {
            return $rows;
        }
        foreach ($declarations as $member) {
            if (! \is_array($member) || ! \is_string($member['name'] ?? null) || ! \is_int($member['line'] ?? null) || false !== ($member['internal'] ?? null)) {
                continue;
            }
            $kind = $methods ? 'method' : ($member['kind'] ?? null);
            if (! \is_string($kind) || ($methods && 'public' !== ($member['visibility'] ?? null))) {
                continue;
            }
            if (! $methods && (! \is_array($member['modifiers'] ?? null) || \in_array('private', $member['modifiers'], true) || \in_array('protected', $member['modifiers'], true))) {
                continue;
            }
            foreach ($items as $item) {
                if (! \is_array($item) || $kind !== ($item['kind'] ?? null) || $member['name'] !== ($item['name'] ?? null) || $member['line'] !== ($item['line'] ?? null)) {
                    continue;
                }
                $status = $item['status'] ?? null;
                if ('candidate' !== $status && 'explicit-api' !== $status) {
                    continue;
                }
                $signature = $methods ? ($member['signature'] ?? null) : ($member['type'] ?? null);
                $doc = $member['phpDoc'] ?? null;
                $rows[] = [
                    'name' => $member['name'],
                    'kind' => $kind,
                    'line' => $member['line'],
                    'status' => $status,
                    'signature' => \is_string($signature) ? $signature : null,
                    'phpDoc' => \is_string($doc) ? $doc : null,
                ];

                break;
            }
        }

        return $rows;
    }

    /** @return list<array{path: string, sha256: string}> */
    private function evidence(mixed $inventory): array
    {
        $sources = [];
        if (\is_array($inventory) && \is_array($inventory['sources'] ?? null)) {
            foreach ($inventory['sources'] as $source) {
                if (\is_array($source) && 'evidence' === ($source['role'] ?? null) && \is_string($source['path'] ?? null) && \is_string($source['sha256'] ?? null)) {
                    $sources[] = ['path' => $source['path'], 'sha256' => $source['sha256']];
                }
            }
        }

        return $sources;
    }
}
