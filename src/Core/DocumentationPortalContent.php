<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\ApiMember;
use KaririCode\Devkit\Documentation\ApiReference;
use KaririCode\Devkit\Documentation\ApiStatus;
use KaririCode\Devkit\Documentation\EvidenceIndex;
use KaririCode\Devkit\Documentation\HydratedPage;
use KaririCode\Devkit\Documentation\Inventory;
use KaririCode\Devkit\Documentation\InventoryRecord;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\MarkdownText;
use KaririCode\Devkit\Documentation\MemberKind;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Documentation\PortalContent;
use KaririCode\Devkit\Documentation\PortalPageKind;
use KaririCode\Devkit\Documentation\PortalRoute;
use KaririCode\Devkit\Documentation\SectionReport;
use KaririCode\Devkit\Documentation\Visibility;
use KaririCode\Devkit\Exception\InvalidDocumentationPortalArtifactException;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Fills the pages of a documentation portal with the documents, the API and the images of one component, from its
 * knowledge export and its source tree.
 *
 * The sources have to be the ones that the export lists, before and after they are read. No PHP is run and no Markdown
 * is rendered.
 *
 * @internal
 */
final readonly class DocumentationPortalContent
{
    public function __construct(private DocumentationInventory $inventory = new DocumentationInventory()) {}

    /**
     * The content of every route and the assets, read from a source tree that must
     * match the admitted inventory before and after it is read.
     */
    public function build(string $root, string $bytes, bool $publication = true): PortalContent
    {
        $catalog = new DocumentationPortalCatalog()->build([$bytes], $publication);
        if (! $catalog->passed) {
            return new PortalContent($catalog, $catalog->issues);
        }
        $sections = $this->sections($bytes);
        $inventory = $this->inventory->discover($root);
        if (InventoryRecord::fields($inventory) !== $sections->value(KnowledgeSection::Inventory->value)) {
            return new PortalContent($catalog, ['Local source inventory does not match the admitted artifact.']);
        }

        $issues = [];
        $pages = [];
        foreach ($catalog->routes as $route) {
            $pages[] = new HydratedPage($route, match (true) {
                $route->kind->isDeclaration() => $this->reference($route, $sections->value(KnowledgeSection::Declarations->value), $issues),
                null !== $route->source => $this->document($root, $route->source, $route->sha256, $issues),
                default => $this->index($route->kind, $sections, $inventory),
            });
        }
        $assets = new DocumentationPortalAssets()->hydrate($root, $inventory->sources, $issues);
        if (InventoryRecord::fields($inventory) !== InventoryRecord::fields($this->inventory->discover($root))) {
            $issues[] = 'Source inventory changed during portal hydration.';
        }

        return new PortalContent($catalog, $issues, $pages, $assets);
    }

    private function sections(string $bytes): DocumentationJsonFields
    {
        $artifact = DocumentationJsonFields::of(json_decode($bytes, true, flags: JSON_THROW_ON_ERROR));

        return DocumentationJsonFields::of($artifact?->value('sections')) ?? throw InvalidDocumentationPortalArtifactException::artifactRejected();
    }

    /** What an index shows beside its links; null when it only leads to other pages. */
    private function index(PortalPageKind $kind, DocumentationJsonFields $sections, Inventory $inventory): EvidenceIndex|SectionReport|null
    {
        return match ($kind) {
            PortalPageKind::Architecture => $this->report(KnowledgeSection::Architecture, $sections),
            PortalPageKind::Traceability => $this->report(KnowledgeSection::Traceability, $sections),
            PortalPageKind::Evidence => new EvidenceIndex($inventory),
            default => null,
        };
    }

    private function report(KnowledgeSection $section, DocumentationJsonFields $sections): SectionReport
    {
        return new SectionReport($section, $sections->value($section->value));
    }

    /**
     * The text of a document; null, with an issue, when it is not the text the route was generated from.
     *
     * @param list<string> $issues
     */
    private function document(string $root, string $source, ?Sha256 $sha256, array &$issues): ?MarkdownText
    {
        $bytes = @file_get_contents($root . '/' . $source);
        if (false === $bytes || true !== $sha256?->matches($bytes)) {
            $issues[] = 'Markdown source digest mismatch: ' . $source;

            return null;
        }

        return new MarkdownText($bytes);
    }

    /**
     * The API reference of the declaration a route was generated from, with the members
     * its surface lists as API.
     *
     * @param list<string> $issues
     */
    private function reference(PortalRoute $route, mixed $declarations, array &$issues): ?ApiReference
    {
        $fields = DocumentationJsonFields::of($declarations);
        $symbol = $this->symbol($route, Decoded::array($fields?->value('symbols')) ?? []);
        $items = $this->surfaceItems($route->title, Decoded::array($fields?->value('apiSurfaces')) ?? []);
        if (! $symbol instanceof DocumentationJsonFields || null === $items) {
            $issues[] = 'Cannot project API declaration: ' . $route->title;

            return null;
        }

        return new ApiReference(
            name: $route->title,
            kind: $symbol->value('kind'),
            phpDoc: $symbol->value('phpDoc'),
            relationships: $symbol->value('resolvedRelationships'),
            methods: $this->members($symbol->value('methods'), $items, true),
            members: $this->members($symbol->value('members'), $items, false),
        );
    }

    /**
     * The first public declaration with the name, file and digest of the route.
     *
     * @param array<array-key, mixed> $symbols
     */
    private function symbol(PortalRoute $route, array $symbols): ?DocumentationJsonFields
    {
        foreach (array_map(DocumentationJsonFields::of(...), $symbols) as $fields) {
            if ($fields instanceof DocumentationJsonFields && $route->title === $fields->value('name') && $route->source === $fields->value('path') && $route->sha256?->digits === $fields->value('sha256') && false === $fields->value('internal')) {
                return $fields;
            }
        }

        return null;
    }

    /**
     * The items of the first API surface with the given name.
     *
     * @param array<array-key, mixed> $surfaces
     * @return list<DocumentationJsonFields>|null
     */
    private function surfaceItems(string $name, array $surfaces): ?array
    {
        foreach (array_map(DocumentationJsonFields::of(...), $surfaces) as $fields) {
            $items = Decoded::array($fields?->value('items'));
            if (null !== $items && $name === $fields?->value('name')) {
                return array_map(static fn(array $item): DocumentationJsonFields => new DocumentationJsonFields($item), Decoded::arrays($items));
            }
        }

        return null;
    }

    /**
     * The methods, or the other members, that the surface items list as explicit API or
     * as candidates.
     *
     * @param list<DocumentationJsonFields> $items
     * @return list<ApiMember>
     */
    private function members(mixed $declarations, array $items, bool $methods): array
    {
        return array_values(array_filter(array_map(fn(mixed $declaration): ?ApiMember => $this->member($declaration, $items, $methods), Decoded::array($declarations) ?? [])));
    }

    /**
     * A member that is published, has a name, a kind and a line, and is listed as API; null for
     * any other member.
     *
     * @param list<DocumentationJsonFields> $items
     */
    private function member(mixed $declaration, array $items, bool $method): ?ApiMember
    {
        $fields = DocumentationJsonFields::of($declaration);
        $kind = $method ? MemberKind::Method->value : $fields?->string('kind');
        $name = $fields?->string('name');
        $line = $fields?->int('line');
        if (! $fields instanceof DocumentationJsonFields || null === $kind || null === $name || null === $line || ! $this->published($fields, $method)) {
            return null;
        }
        $status = $this->listedStatus($items, $kind, $name, $line);
        if (! $status instanceof ApiStatus) {
            return null;
        }

        return new ApiMember($name, $kind, $line, $status, $fields->string($method ? 'signature' : 'type'), $fields->string('phpDoc'));
    }

    /**
     * Whether a member is not internal and is public: a method of public visibility, or
     * another member without the private or protected modifier.
     */
    private function published(DocumentationJsonFields $member, bool $method): bool
    {
        if (false !== $member->value('internal')) {
            return false;
        }
        if ($method) {
            return Visibility::Public->value === $member->value('visibility');
        }
        $modifiers = Decoded::array($member->value('modifiers'));

        return null !== $modifiers && ! \in_array(Modifier::Private->value, $modifiers, true) && ! \in_array(Modifier::Protected->value, $modifiers, true);
    }

    /**
     * The status of the first surface item that lists the member as explicit API or as
     * a candidate.
     *
     * @param list<DocumentationJsonFields> $items
     */
    private function listedStatus(array $items, string $kind, string $name, int $line): ?ApiStatus
    {
        foreach ($items as $item) {
            if ($kind !== $item->value('kind') || $name !== $item->value('name') || $line !== $item->value('line')) {
                continue;
            }
            $status = ApiStatus::tryFrom($item->string('status') ?? '');
            if (true === $status?->isApi()) {
                return $status;
            }
        }

        return null;
    }
}
