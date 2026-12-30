<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\InventoryRecord;
use KaririCode\Devkit\Exception\InvalidDocumentationPortalArtifactException;

/**
 * Hydrate a single admitted artifact against the exact local source inventory.
 * No PHP, Markdown or evidence payload is executed.
 *
 * @internal
 *
 * @phpstan-import-type Route from DocumentationPortalCatalog
 * @phpstan-type Member array{name: string, kind: string, line: int, signature: ?string, phpDoc: ?string}
 * @phpstan-type MemberRow array{name: string, kind: string, line: int, status: string, signature: ?string, phpDoc: ?string}
 */
final readonly class DocumentationPortalContent
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    /** @return array<string, mixed> */
    public function build(string $root, string $bytes, bool $publication = true): array
    {
        $catalog = new DocumentationPortalCatalog()->build([$bytes], $publication);
        $issues = $catalog['issues'];
        $hydrated = $catalog['passed'] ? $this->hydrate($root, $this->sections($bytes), $catalog['routes'], $issues) : ['pages' => [], 'assets' => []];

        return [
            'schemaVersion' => '1.0',
            'catalog' => $catalog,
            'pages' => [] === $issues ? $hydrated['pages'] : [],
            'assets' => [] === $issues ? $hydrated['assets'] : [],
            'passed' => $catalog['passed'] && [] === $issues,
            'issues' => $issues,
        ];
    }

    /** @return array<array-key, mixed> */
    private function sections(string $bytes): array
    {
        $sections = DocumentationJsonFields::of(json_decode($bytes, true, 512, JSON_THROW_ON_ERROR))?->array('sections');
        if (null === $sections) {
            throw InvalidDocumentationPortalArtifactException::artifactRejected();
        }

        return $sections;
    }

    /**
     * The content of every route and the assets, read from a source tree that must
     * match the admitted inventory before and after it is read.
     *
     * @param array<array-key, mixed> $sections
     * @param list<Route> $routes
     * @param list<string> $issues
     * @return array{pages: list<array{route: Route, content: array<string, mixed>}>, assets: list<array{path: string, sha256: string, extension: string, base64: string}>}
     */
    private function hydrate(string $root, array $sections, array $routes, array &$issues): array
    {
        $inventory = $this->inventory->discover($root);
        $admitted = InventoryRecord::fields($inventory);
        if ($admitted !== ($sections['inventory'] ?? null)) {
            $issues[] = 'Local source inventory does not match the admitted artifact.';

            return ['pages' => [], 'assets' => []];
        }
        $pages = [];
        foreach ($routes as $route) {
            $pages[] = ['route' => $route, 'content' => $this->content($root, $route, $sections, $issues)];
        }
        $assets = new DocumentationPortalAssets()->hydrate($root, $inventory->sources, $issues);
        if ($admitted !== InventoryRecord::fields($this->inventory->discover($root))) {
            $issues[] = 'Source inventory changed during portal hydration.';
        }

        return ['pages' => $pages, 'assets' => $assets];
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
     * The API reference of the declaration a route was generated from, with the members
     * its surface lists as API.
     *
     * @param Route $route
     * @param list<string> $issues
     * @return array<string, mixed>
     */
    private function api(array $route, mixed $section, array &$issues): array
    {
        $fields = DocumentationJsonFields::of($section);
        $symbols = $fields?->array('symbols');
        $surfaces = $fields?->array('apiSurfaces');
        $symbol = null === $symbols ? null : $this->declaration($route, $symbols);
        $items = null === $surfaces ? null : $this->surfaceItems($route['title'], $surfaces);
        if (! $symbol instanceof DocumentationJsonFields || null === $items) {
            $issues[] = 'Cannot project API declaration: ' . $route['title'];

            return [];
        }

        return [
            'format' => 'api-reference',
            'name' => $route['title'],
            'kind' => $symbol->value('kind'),
            'phpDoc' => $symbol->value('phpDoc'),
            'relationships' => $symbol->value('resolvedRelationships'),
            'methods' => $this->members($symbol->value('methods'), $items, true),
            'members' => $this->members($symbol->value('members'), $items, false),
        ];
    }

    /**
     * The first public declaration with the name, file and digest of the route.
     *
     * @param Route $route
     * @param array<array-key, mixed> $symbols
     */
    private function declaration(array $route, array $symbols): ?DocumentationJsonFields
    {
        foreach (array_map(DocumentationJsonFields::of(...), $symbols) as $fields) {
            if ($fields instanceof DocumentationJsonFields && $route['title'] === $fields->value('name') && $route['source'] === $fields->value('path') && $route['sha256'] === $fields->value('sha256') && false === $fields->value('internal')) {
                return $fields;
            }
        }

        return null;
    }

    /**
     * The items of the first API surface with the given name.
     *
     * @param array<array-key, mixed> $surfaces
     * @return array<array-key, mixed>|null
     */
    private function surfaceItems(string $name, array $surfaces): ?array
    {
        foreach (array_map(DocumentationJsonFields::of(...), $surfaces) as $fields) {
            $items = $fields?->array('items');
            if (null !== $items && $name === $fields?->value('name')) {
                return $items;
            }
        }

        return null;
    }

    /**
     * The methods, or the other members, that the surface items list as explicit API or
     * as candidates.
     *
     * @param array<array-key, mixed> $items
     * @return list<MemberRow>
     */
    private function members(mixed $declarations, array $items, bool $methods): array
    {
        $rows = [];
        if (! \is_array($declarations)) {
            return $rows;
        }
        foreach (array_map(fn(mixed $declaration): ?array => $this->shownMember($declaration, $methods), $declarations) as $member) {
            $status = null === $member ? null : $this->listedStatus($items, $member);
            if (null === $member || null === $status) {
                continue;
            }
            $rows[] = [
                'name' => $member['name'],
                'kind' => $member['kind'],
                'line' => $member['line'],
                'status' => $status,
                'signature' => $member['signature'],
                'phpDoc' => $member['phpDoc'],
            ];
        }

        return $rows;
    }

    /**
     * A declared member that is published and has a name, a kind and a line; null for
     * any other member.
     *
     * @return Member|null
     */
    private function shownMember(mixed $declaration, bool $methods): ?array
    {
        $member = DocumentationJsonFields::of($declaration);
        $kind = $methods ? 'method' : $member?->string('kind');
        if (! $member instanceof DocumentationJsonFields || null === $kind || ! $this->published($member, $methods)) {
            return null;
        }
        $name = $member->string('name');
        $line = $member->int('line');
        if (null === $name || null === $line) {
            return null;
        }

        return ['name' => $name, 'kind' => $kind, 'line' => $line, 'signature' => $member->string($methods ? 'signature' : 'type'), 'phpDoc' => $member->string('phpDoc')];
    }

    /**
     * Whether a member is not internal and is public: a method of public visibility, or
     * another member without the private or protected modifier.
     */
    private function published(DocumentationJsonFields $member, bool $methods): bool
    {
        if (false !== $member->value('internal')) {
            return false;
        }
        if ($methods) {
            return 'public' === $member->value('visibility');
        }
        $modifiers = $member->array('modifiers');

        return null !== $modifiers && ! \in_array('private', $modifiers, true) && ! \in_array('protected', $modifiers, true);
    }

    /**
     * The status of the first surface item that lists the member as explicit API or as
     * a candidate.
     *
     * @param array<array-key, mixed> $items
     * @param Member $member
     */
    private function listedStatus(array $items, array $member): ?string
    {
        foreach (array_map(DocumentationJsonFields::of(...), $items) as $fields) {
            if (! $fields instanceof DocumentationJsonFields || $member['kind'] !== $fields->value('kind') || $member['name'] !== $fields->value('name') || $member['line'] !== $fields->value('line')) {
                continue;
            }
            $status = $fields->string('status');
            if ('candidate' === $status || 'explicit-api' === $status) {
                return $status;
            }
        }

        return null;
    }

    /** @return list<array{path: string, sha256: string}> */
    private function evidence(mixed $inventory): array
    {
        $evidence = [];
        foreach (array_map(DocumentationJsonFields::of(...), DocumentationJsonFields::of($inventory)?->array('sources') ?? []) as $fields) {
            $path = $fields?->string('path');
            $sha256 = $fields?->string('sha256');
            if ('evidence' === $fields?->value('role') && null !== $path && null !== $sha256) {
                $evidence[] = ['path' => $path, 'sha256' => $sha256];
            }
        }

        return $evidence;
    }
}
